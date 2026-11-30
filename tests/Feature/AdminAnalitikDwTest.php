<?php

namespace Tests\Feature;

use App\Models\Akun;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Halaman Analisis Pelayanan Donor dan Persediaan Darah (ADMIN) membaca koneksi `dw` (warehouse).
 * Fixture DW kecil di SQLite memori dengan nilai yang dihitung manual (lihat komentar pada buatDw()).
 */
class AdminAnalitikDwTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.dw' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        DB::purge('dw');
    }

    public function test_tamu_diarahkan_ke_login_dan_peran_lain_ditolak(): void
    {
        $this->buatDw();
        $this->get('/admin/analitik')->assertRedirect(route('login'));
        foreach (['PETUGAS', 'PENDONOR'] as $peran) {
            $this->actingAs($this->akun($peran))->get('/admin/analitik')->assertForbidden();
        }
    }

    public function test_tahapan_pelayanan_dan_penyumbangan_dibaca_dari_warehouse(): void
    {
        $this->buatDw();
        $res = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik')->assertOk();

        $p = $res->viewData('pelayanan');
        $this->assertSame([34, 33, 30, 30, 29, 28, 1, 1, 1, 1, 1],
            [$p['pendaftaran'], $p['pendonor_unik'], $p['hadir'], $p['diseleksi'], $p['layak'], $p['berhasil'], $p['gagal'],
                $p['dibatalkan'], $p['tidak_hadir'], $p['dihentikan'], $p['terbuka']]);
        // tahapan akhir + hasil lain menutup total pendaftaran
        $this->assertSame($p['pendaftaran'], $p['hadir'] + $p['dibatalkan'] + $p['tidak_hadir'] + $p['dihentikan'] + $p['terbuka']);

        $y = $res->viewData('penyumbangan');
        $this->assertSame([3, 1, 2, 1350], [$y['berhasil'], $y['gagal'], $y['pendonor_unik_berhasil'], $y['volume']]);
        $res->assertSee('Diperbarui 29 November 2026, 10.00 WIB')->assertDontSee('untuk demo');
        $res->assertDontSee('11.00'); // run GAGAL lebih baru tidak dipakai
    }

    public function test_bagian_atas_ringkas_tanpa_panel_teknis(): void
    {
        $this->buatDw();
        $res = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik')->assertOk();
        $res->assertSeeInOrder(['Analisis Donor', 'Data sintetis · Diperbarui 29 November 2026, 10.00 WIB', 'Pilih Periode dan Golongan Darah']);
        foreach (['Pembaruan Data Analisis', 'Informasi teknis', 'bukan data pendonor nyata', 'baca-saja', 'Baris dimuat', 'cube OLAP'] as $teks) {
            $res->assertDontSee($teks);
        }
        $this->assertNotNull($res->viewData('etl'), 'metadata pembaruan tetap dibaca dari etl_run');

        // penanda sintetis mengikuti metadata warehouse, bukan selalu tampil
        DB::connection('dw')->table('etl_run')->where('status', 'SUKSES')->update(['catatan' => 'rekonsiliasi lulus']);
        $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik')->assertOk()
            ->assertSee('Diperbarui 29 November 2026, 10.00 WIB')->assertDontSee('Data sintetis');
    }

    public function test_halaman_analitik_tanpa_identitas_pendonor(): void
    {
        $this->buatDw();
        config(['udd.analitik_rincian_lengkap' => true]);
        $admin = $this->akun('ADMIN');
        foreach (['', '?level=kecamatan&induk=35.78', '?level=kelurahan&induk=35.78.03', '?tanggal=2026-10-31'] as $u) {
            $html = $this->actingAs($admin)->get('/admin/analitik'.$u)->assertOk()->getContent();
            // kunci pendonor (pseudonim di warehouse) tidak pernah dikirim ke halaman; tidak ada pola NIK 16 digit
            foreach (['P1', 'Q1', 'R1', 'S1', 'T1', 'kunci_pendonor'] as $k) {
                $this->assertDoesNotMatchRegularExpression('/\b'.$k.'\b/', strip_tags($html), "$k tidak boleh tampil ($u)");
            }
            $this->assertDoesNotMatchRegularExpression('/\b\d{16}\b/', $html);
        }
    }

    public function test_rincian_wilayah_lengkap_hanya_dengan_konfigurasi_server_dan_data_sintetis(): void
    {
        $this->buatDw();
        $admin = $this->akun('ADMIN');
        config(['udd.analitik_rincian_lengkap' => true]);

        // kecamatan Kota Surabaya: semua tampil sendiri, termasuk Gubeng (2 pendonor), tanpa baris gabungan
        $w = $this->actingAs($admin)->get('/admin/analitik?level=kecamatan&induk=35.78')->assertOk()->viewData('wilayah');
        $this->assertSame(['Gubeng' => 2, 'Rungkut' => 15, 'Tenggilis Mejoyo' => 6], collect($w['baris'])->pluck('pendonor_unik', 'nama')->sortKeys()->all());
        $this->assertNull($w['gabungan']);

        // kelurahan Rungkut: Medokan Ayu tampil dengan angka 1, tanpa penyamaran
        $res = $this->actingAs($admin)->get('/admin/analitik?level=kelurahan&induk=35.78.03')->assertOk();
        $w = $res->viewData('wilayah');
        $this->assertSame(['Kalirungkut' => [6, 6, 4], 'Medokan Ayu' => [1, 1, 0], 'Rungkut Kidul' => [7, 6, 7], 'Wonorejo' => [2, 2, 0]],
            collect($w['baris'])->mapWithKeys(fn ($r) => [$r['nama'] => [$r['pendaftaran'], $r['pendonor_unik'], $r['berhasil']]])->sortKeys()->all());
        $this->assertFalse($w['ditahan']);
        $res->assertSee('Medokan Ayu')->assertDontSee('digabung')->assertDontSee('kurang dari 5 pendonor');
        $this->assertSame($w['total']['pendaftaran'], array_sum(array_column($w['baris'], 'pendaftaran')));

        // kecamatan yang dahulu digabung kini dapat dibuka
        $this->assertSame(['Gubeng'], array_column($this->actingAs($admin)->get('/admin/analitik?level=kelurahan&induk=35.78.04')->viewData('wilayah')['baris'], 'nama'));
    }

    public function test_rincian_lengkap_tidak_aktif_tanpa_syarat_server(): void
    {
        $this->buatDw();
        $admin = $this->akun('ADMIN');

        // 1. parameter URL tidak dapat menyalakan mode rincian lengkap
        config(['udd.analitik_rincian_lengkap' => false]);
        $w = $this->actingAs($admin)->get('/admin/analitik?level=kelurahan&induk=35.78.03&rincian_lengkap=1&udd_analitik_rincian_lengkap=1')->assertOk()->viewData('wilayah');
        $this->assertSame(['Rungkut Kidul'], array_column($w['baris'], 'nama'));

        // 2. konfigurasi aktif tetapi data warehouse tidak bertanda sintetis -> perlindungan kelompok kecil tetap berlaku
        config(['udd.analitik_rincian_lengkap' => true]);
        DB::connection('dw')->table('etl_run')->where('status', 'SUKSES')->update(['catatan' => 'rekonsiliasi lulus']);
        $res = $this->actingAs($admin)->get('/admin/analitik?level=kelurahan&induk=35.78.03')->assertOk();
        $this->assertSame(['Rungkut Kidul'], array_column($res->viewData('wilayah')['baris'], 'nama'));
        $res->assertDontSee('Medokan Ayu')->assertSee('digabung');

        // 3. lingkungan production tidak pernah memakai rincian lengkap
        DB::connection('dw')->table('etl_run')->where('status', 'SUKSES')->update(['catatan' => 'DATA SINTETIS']);
        $this->app['env'] = 'production';
        $w = $this->actingAs($admin)->get('/admin/analitik?level=kelurahan&induk=35.78.03')->assertOk()->viewData('wilayah');
        $this->assertSame(['Rungkut Kidul'], array_column($w['baris'], 'nama'));
    }

    public function test_persediaan_tanpa_tanda_bintang_dan_ambang_null_tetap_tidak_dinilai(): void
    {
        $this->buatDw();
        $res = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik?tanggal=2026-10-31')->assertOk();
        $html = $res->getContent();
        $this->assertDoesNotMatchRegularExpression('/\d\*/', strip_tags($html), 'angka stok tidak boleh ditempeli *');
        $this->assertStringNotContainsString('Tanda *', $html);
        $s = $res->viewData('persediaan');
        $this->assertSame(['stok' => 1, 'minimum' => null, 'rendah' => null], $s['komponen']['FFP']['sel']['A+']);
        $res->assertSee('Jumlah minimum belum ditetapkan')                // indikator terpisah (tooltip + keterangan)
            ->assertSee('<abbr title="Fresh Frozen Plasma">FFP</abbr>', false)
            ->assertDontSee('FFP - Fresh Frozen Plasma');
    }

    public function test_bahasa_halaman_tanpa_istilah_teknis_dan_tanpa_em_dash(): void
    {
        $this->buatDw();
        $html = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik?tanggal=2026-10-31')->assertOk()
            ->assertSee('Analisis Donor')->assertSee('Lihat rincian')
            ->assertSee('Dihitung dari riwayat unit darah')
            // istilah UDD: pendaftaran, orang, kehadiran, donor berhasil dibedakan
            ->assertSee('Jumlah pendaftaran jadwal donor')->assertSee('Jumlah pendonor yang mendaftar jadwal (orang)')
            ->assertSee('Tingkat kehadiran pendonor (check-in)')->assertSee('Kehadiran pendonor (check-in)')
            ->assertSee('Jumlah donor berhasil')->assertSee('Jumlah pendonor yang berhasil mendonor (orang)')
            ->getContent();
        foreach (['—', 'REKONSTRUKSI_MODEL', 'drill', 'distinct', '(F1', '(F3', '(F4', 'Jenis baris', 'jb_demo', 'Pemesan', 'Hadir dan check-in'] as $istilah) {
            $this->assertStringNotContainsString($istilah, $html, "istilah '$istilah' tidak boleh tampil");
        }
        // kode cakupan internal boleh ada di URL tautan, tetapi tidak di teks yang terlihat
        foreach (['KOTA_FOKUS', 'LUAR_KOTA_FOKUS', 'BELUM_TERPETAKAN'] as $kode) {
            $this->assertStringNotContainsString($kode, strip_tags($html), "kode '$kode' tidak boleh tampil sebagai teks");
        }
    }

    public function test_filter_tahun_dan_golongan_hanya_mengenai_bagian_yang_relevan(): void
    {
        $this->buatDw();
        $admin = $this->akun('ADMIN');
        $semua = $this->actingAs($admin)->get('/admin/analitik')->viewData('pelayanan');

        $p = $this->actingAs($admin)->get('/admin/analitik?tahun=2025')->assertOk()->viewData('pelayanan');
        $this->assertSame([23, 23, 21], [$p['pendaftaran'], $p['pendonor_unik'], $p['berhasil']]);

        $res = $this->actingAs($admin)->get('/admin/analitik?abo=O')->assertOk();
        $this->assertSame($semua, $res->viewData('pelayanan'), 'filter golongan tidak boleh mengubah bagian pelayanan');
        $this->assertSame(2, $res->viewData('penyumbangan')['berhasil']);

        $this->actingAs($admin)->get('/admin/analitik?tahun=abc')->assertSessionHasErrors('tahun');
        $this->actingAs($admin)->get('/admin/analitik?abo=X')->assertSessionHasErrors('abo');
        $this->actingAs($admin)->get('/admin/analitik?level=provinsi')->assertSessionHasErrors('level');
    }

    public function test_tren_membedakan_nol_bulan_berjalan_dan_bulan_mendatang(): void
    {
        $this->buatDw();
        $res = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik?tahun=2026')->assertOk();
        $tren = collect($res->viewData('trenPelayanan'))->keyBy('kunci');
        $this->assertSame(['lengkap', 0], [$tren[1]['status'], $tren[1]['pendaftaran']]);   // Jan 2026: 0 kejadian, bukan kosong
        $this->assertSame(['lengkap', 10], [$tren[10]['status'], $tren[10]['pendaftaran']]);
        $this->assertSame('berjalan', $tren[11]['status']);                                // ETL 29 Nov 2026
        $this->assertSame(['akan_datang', 1], [$tren[12]['status'], $tren[12]['pendaftaran']]); // pendaftaran jadwal mendatang
        $tr4 = collect($res->viewData('trenPenyumbangan'))->keyBy('kunci');
        $this->assertNull($tr4[12]['berhasil']);                                             // belum ada data, bukan nol
        $this->assertSame(0, $tr4[1]['berhasil']);

        $tahunan = collect($this->actingAs($this->akun('ADMIN'))->get('/admin/analitik')->viewData('trenPelayanan'))->keyBy('kunci');
        $this->assertSame([23, 'lengkap'], [$tahunan[2025]['pendaftaran'], $tahunan[2025]['status']]);
        $this->assertSame('berjalan', $tahunan[2026]['status']);
    }

    public function test_sebaran_wilayah_menggabungkan_kelompok_kecil_dan_menutup_inferensi(): void
    {
        $this->buatDw();
        $admin = $this->akun('ADMIN');
        config(['udd.analitik_rincian_lengkap' => false]); // perilaku bawaan / data nyata

        $w = $this->actingAs($admin)->get('/admin/analitik?tahun=2025')->viewData('wilayah');
        $this->assertSame(['KOTA_FOKUS' => 24, 'LUAR_KOTA_FOKUS' => 5, 'BELUM_TERPETAKAN' => 5],
            collect($w['baris'])->pluck('pendaftaran', 'kode')->all(), 'sebaran selalu seluruh periode (filter tahun diabaikan)');

        // kecamatan Kota Surabaya: Gubeng (2 pendonor) kecil -> digabung bersama wilayah terkecil berikutnya (Tenggilis, 6)
        $w = $this->actingAs($admin)->get('/admin/analitik?level=kecamatan&induk=35.78')->assertOk()->viewData('wilayah');
        $this->assertSame(['Rungkut'], array_column($w['baris'], 'nama'));
        $this->assertSame(['jumlah_wilayah' => 2, 'pendaftaran' => 8, 'pendonor_unik' => 8, 'berhasil' => 8], $w['gabungan']);

        // kelurahan Rungkut: Medokan Ayu (1) + Wonorejo (2) = 3 < 5 -> ditambah Kalirungkut; Rungkut Kidul tetap tampil
        $res = $this->actingAs($admin)->get('/admin/analitik?level=kelurahan&induk=35.78.03')->assertOk();
        $w = $res->viewData('wilayah');
        $this->assertSame(['Rungkut Kidul'], array_column($w['baris'], 'nama'));
        $this->assertSame(3, $w['gabungan']['jumlah_wilayah']);
        $this->assertGreaterThanOrEqual(5, $w['gabungan']['pendonor_unik']);
        // tidak ada nilai satu wilayah kecil yang dapat dihitung dari total induk dikurangi baris yang tampil
        $this->assertSame($w['total']['pendaftaran'] - 7, $w['gabungan']['pendaftaran']);
        $res->assertDontSee('Medokan Ayu')->assertDontSee('Wonorejo');

        // Tenggilis (6 pendonor) ikut digabung di tingkat kecamatan; membuka rinciannya lewat URL akan membuka nilai Gubeng (8 - 6 = 2)
        $res = $this->actingAs($admin)->get('/admin/analitik?level=kelurahan&induk=35.78.05')->assertOk();
        $this->assertTrue($res->viewData('wilayah')['ditahan']);
        $this->assertSame([], $res->viewData('wilayah')['baris']);

        // semua kelurahan Gubeng kecil -> rincian ditahan dengan penjelasan
        $res = $this->actingAs($admin)->get('/admin/analitik?level=kelurahan&induk=35.78.04')->assertOk();
        $this->assertTrue($res->viewData('wilayah')['ditahan']);
        $res->assertSee('Rincian kelurahan belum dapat ditampilkan karena jumlah pendonor pada kelompok tersebut terlalu sedikit.');
    }

    public function test_persediaan_per_tanggal_ambang_null_dan_tanggal_tanpa_data(): void
    {
        $this->buatDw();
        $admin = $this->akun('ADMIN');
        $res = $this->actingAs($admin)->get('/admin/analitik')->assertOk();
        $this->assertSame('2026-10-31', $res->viewData('tanggalPersediaan'));            // default = tanggal terakhir yang berdata
        $s = $res->viewData('persediaan');
        $this->assertSame([6, 0, 1], [$s['komponen']['FFP']['total'], $s['komponen']['FFP']['rendah'], $s['komponen']['FFP']['tanpa_ambang']]);
        $this->assertNull($s['komponen']['FFP']['sel']['A+']['rendah']);                // ambang NULL bukan "rendah"
        $this->assertSame([2, 1], [$s['komponen']['PRC']['total'], $s['komponen']['PRC']['rendah']]); // stok 2 <= minimum 4
        $this->assertSame(3, $this->actingAs($admin)->get('/admin/analitik?tanggal=2026-10-30')->viewData('persediaan')['komponen']['FFP']['total']);

        // akhir bulan = tanggal terakhir berdata pada bulan itu, bukan jumlah antarhari (Okt: 6, bukan 3+6)
        $akhir = $res->viewData('persediaanAkhirBulan');
        $this->assertSame(['2026-09-15', 9], [$akhir[9]['tanggal'], $akhir[9]['stok']['FFP']]);
        $this->assertSame(['2026-10-31', 6], [$akhir[10]['tanggal'], $akhir[10]['stok']['FFP']]);
        // tanggal data terakhir yang bukan hari terakhir kalender tidak boleh tampil sebagai "akhir bulan"
        $this->assertSame([false, true], [$akhir[9]['akhir_bulan_kalender'], $akhir[10]['akhir_bulan_kalender']]);
        $res->assertSee('Persediaan pada tanggal data terakhir setiap bulan')
            ->assertSee('15-09-2026 (bukan akhir bulan; data terakhir yang tersedia)')
            ->assertSee('31-10-2026 (akhir bulan)')
            ->assertDontSee('Persediaan akhir bulan');

        $this->actingAs($admin)->get('/admin/analitik?tanggal=2026-10-29')->assertOk()
            ->assertViewHas('persediaan', [])->assertSee('Data persediaan untuk tanggal ini tidak tersedia');
    }

    public function test_warehouse_tidak_tersedia_tidak_500(): void
    {
        config(['database.connections.dw' => ['driver' => 'sqlite', 'database' => storage_path('tidak-ada/dw.sqlite'), 'prefix' => '']]);
        DB::purge('dw');
        $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik')->assertOk()
            ->assertSee('Data analisis sedang tidak dapat dibaca')->assertViewHas('tersedia', false);
    }

    public function test_warehouse_kosong_menampilkan_status_kosong(): void
    {
        $this->buatDw(false);
        $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik')->assertOk()
            ->assertSee('Belum ada data')->assertViewHas('tersedia', true);
    }

    public function test_navigasi_admin_memuat_tautan_analisis(): void
    {
        $this->buatDw();
        $this->actingAs($this->akun('ADMIN'))->get(route('admin.home'))->assertOk()->assertSee(route('admin.analitik'));
    }

    private function akun(string $peran): Akun
    {
        $n = ++$this->seq;

        return Akun::create(['email' => "analitik-$n@example.test", 'password_hash' => 'x', 'peran' => $peran, 'status_akun' => 'AKTIF']);
    }

    /**
     * Pelayanan (34 pendaftaran, 33 pendonor berbeda; P1 mendaftar dua kali):
     *  Rungkut Kidul P1-P6 2025-03 berhasil + P1 2026-10 berhasil | Kalirungkut Q1-Q4 berhasil, Q5 gagal, Q6 tidak layak (2025-11)
     *  Medokan Ayu R1 batal | Wonorejo S1 tidak hadir, S2 dihentikan praseleksi | Gubeng T1-T2 berhasil (2026-10)
     *  Tenggilis U1-U6 berhasil (2025-03) | Sidoarjo V1-V5 berhasil (2025-11) | belum terpetakan W1-W4 berhasil 2026-10, W5 masih terjadwal 2026-12.
     */
    private function buatDw(bool $isi = true): void
    {
        $s = Schema::connection('dw');
        $s->create('dim_waktu', function (Blueprint $t) {
            $t->integer('sk_waktu')->primary(); $t->date('tanggal'); $t->smallInteger('tahun'); $t->string('kuartal');
            $t->tinyInteger('bulan_no'); $t->string('bulan_nama');
        });
        $s->create('dim_wilayah', function (Blueprint $t) {
            $t->integer('sk_wilayah')->primary(); $t->string('kode_kelurahan')->nullable(); $t->string('kelurahan');
            $t->string('kode_kecamatan'); $t->string('kecamatan'); $t->string('kode_kabkota'); $t->string('kabkota');
            $t->string('cakupan_analitik'); $t->tinyInteger('urut_cakupan');
        });
        $s->create('dim_golongan', function (Blueprint $t) {
            $t->integer('sk_golongan')->primary(); $t->string('abo'); $t->string('label'); $t->tinyInteger('urut_label');
        });
        $s->create('dim_komponen', function (Blueprint $t) {
            $t->integer('sk_komponen')->primary(); $t->string('kode_komponen'); $t->string('nama_komponen');
        });
        $s->create('fact_pelayanan_donor', function (Blueprint $t) {
            $t->bigInteger('id_pemesanan')->primary(); $t->integer('sk_waktu'); $t->integer('sk_wilayah'); $t->string('kunci_pendonor');
            foreach (['status_final', 'jumlah_pemesanan', 'dibatalkan', 'tidak_hadir', 'dihentikan_praseleksi', 'checkin', 'diseleksi',
                'seleksi_layak', 'penyumbangan_berhasil', 'penyumbangan_gagal'] as $k) {
                $t->tinyInteger($k);
            }
            $t->integer('volume_ml_berhasil');
        });
        $s->create('fact_penyumbangan', function (Blueprint $t) {
            $t->bigInteger('id_penyumbangan')->primary(); $t->integer('sk_waktu'); $t->integer('sk_golongan');
            $t->string('kunci_pendonor_berhasil')->nullable(); $t->tinyInteger('berhasil'); $t->tinyInteger('gagal'); $t->integer('volume_ml_berhasil');
        });
        $s->create('fact_persediaan_harian', function (Blueprint $t) {
            $t->integer('sk_waktu'); $t->integer('sk_komponen'); $t->integer('sk_golongan'); $t->integer('stok_efektif');
            $t->integer('jumlah_minimum')->nullable(); $t->tinyInteger('flag_rendah')->nullable(); $t->string('jenis_baris');
        });
        $s->create('etl_run', function (Blueprint $t) {
            $t->id(); $t->string('job'); $t->dateTime('selesai'); $t->string('status');
            $t->integer('n_f1'); $t->integer('n_f4'); $t->integer('n_f3'); $t->string('catatan');
        });
        if (! $isi) {
            return;
        }
        $db = DB::connection('dw');
        $tgl = fn ($sk, $d, $th, $q, $b, $n) => ['sk_waktu' => $sk, 'tanggal' => $d, 'tahun' => $th, 'kuartal' => $q, 'bulan_no' => $b, 'bulan_nama' => $n];
        $db->table('dim_waktu')->insert([
            $tgl(20250310, '2025-03-10', 2025, 'Q1', 3, 'Maret'), $tgl(20251105, '2025-11-05', 2025, 'Q4', 11, 'November'),
            $tgl(20260915, '2026-09-15', 2026, 'Q3', 9, 'September'), $tgl(20261029, '2026-10-29', 2026, 'Q4', 10, 'Oktober'),
            $tgl(20261030, '2026-10-30', 2026, 'Q4', 10, 'Oktober'), $tgl(20261031, '2026-10-31', 2026, 'Q4', 10, 'Oktober'),
            $tgl(20261210, '2026-12-10', 2026, 'Q4', 12, 'Desember'),
        ]);
        $wil = fn ($sk, $kel, $nama, $kec, $namaKec, $kab, $namaKab, $cak, $urut) => ['sk_wilayah' => $sk, 'kode_kelurahan' => $kel, 'kelurahan' => $nama,
            'kode_kecamatan' => $kec, 'kecamatan' => $namaKec, 'kode_kabkota' => $kab, 'kabkota' => $namaKab, 'cakupan_analitik' => $cak, 'urut_cakupan' => $urut];
        $db->table('dim_wilayah')->insert([
            $wil(-1, null, 'Belum terpetakan', '-1', 'Belum terpetakan', '-1', 'Belum terpetakan', 'BELUM_TERPETAKAN', 3),
            $wil(1, '35.78.03.1001', 'Rungkut Kidul', '35.78.03', 'Rungkut', '35.78', 'Kota Surabaya', 'KOTA_FOKUS', 1),
            $wil(2, '35.78.03.1002', 'Kalirungkut', '35.78.03', 'Rungkut', '35.78', 'Kota Surabaya', 'KOTA_FOKUS', 1),
            $wil(3, '35.78.03.1003', 'Medokan Ayu', '35.78.03', 'Rungkut', '35.78', 'Kota Surabaya', 'KOTA_FOKUS', 1),
            $wil(4, '35.78.03.1004', 'Wonorejo', '35.78.03', 'Rungkut', '35.78', 'Kota Surabaya', 'KOTA_FOKUS', 1),
            $wil(5, '35.78.04.1001', 'Gubeng', '35.78.04', 'Gubeng', '35.78', 'Kota Surabaya', 'KOTA_FOKUS', 1),
            $wil(7, '35.78.05.1001', 'Tenggilis Mejoyo', '35.78.05', 'Tenggilis Mejoyo', '35.78', 'Kota Surabaya', 'KOTA_FOKUS', 1),
            $wil(6, '35.15.01.2001', 'Sidoarjo', '35.15.01', 'Sidoarjo', '35.15', 'Kab. Sidoarjo', 'LUAR_KOTA_FOKUS', 2),
        ]);
        $db->table('dim_golongan')->insert([
            ['sk_golongan' => 1, 'abo' => 'O', 'label' => 'O+', 'urut_label' => 7],
            ['sk_golongan' => 2, 'abo' => 'A', 'label' => 'A+', 'urut_label' => 1],
        ]);
        $db->table('dim_komponen')->insert([['sk_komponen' => 1, 'kode_komponen' => 'FFP', 'nama_komponen' => 'Fresh Frozen Plasma'], ['sk_komponen' => 2, 'kode_komponen' => 'PRC', 'nama_komponen' => 'Packed Red Cells']]);

        $hasil = [
            'BERHASIL' => [1, 0, 0, 0, 1, 1, 1, 1, 0], 'GAGAL' => [1, 0, 0, 0, 1, 1, 1, 0, 1], 'TIDAK_LAYAK' => [1, 0, 0, 0, 1, 1, 0, 0, 0],
            'BATAL' => [1, 1, 0, 0, 0, 0, 0, 0, 0], 'TIDAK_HADIR' => [1, 0, 1, 0, 0, 0, 0, 0, 0], 'HENTI' => [1, 0, 0, 1, 0, 0, 0, 0, 0],
            'TERBUKA' => [0, 0, 0, 0, 0, 0, 0, 0, 0],
        ];
        $id = 0;
        $baris = [];
        $f = function ($w, $wil, $kunci, $h) use (&$id, &$baris, $hasil) {
            $v = $hasil[$h];
            $baris[] = ['id_pemesanan' => ++$id, 'sk_waktu' => $w, 'sk_wilayah' => $wil, 'kunci_pendonor' => $kunci, 'jumlah_pemesanan' => 1,
                'status_final' => $v[0], 'dibatalkan' => $v[1], 'tidak_hadir' => $v[2], 'dihentikan_praseleksi' => $v[3], 'checkin' => $v[4],
                'diseleksi' => $v[5], 'seleksi_layak' => $v[6], 'penyumbangan_berhasil' => $v[7], 'penyumbangan_gagal' => $v[8], 'volume_ml_berhasil' => $v[7] * 350];
        };
        foreach (range(1, 6) as $i) {
            $f(20250310, 1, "P$i", 'BERHASIL');
            $f(20250310, 7, "U$i", 'BERHASIL');
            $f(20251105, 2, "Q$i", $i <= 4 ? 'BERHASIL' : ($i === 5 ? 'GAGAL' : 'TIDAK_LAYAK'));
        }
        $f(20261030, 1, 'P1', 'BERHASIL');
        $f(20261030, 3, 'R1', 'BATAL');
        $f(20261031, 4, 'S1', 'TIDAK_HADIR');
        $f(20261031, 4, 'S2', 'HENTI');
        $f(20261031, 5, 'T1', 'BERHASIL');
        $f(20261031, 5, 'T2', 'BERHASIL');
        foreach (range(1, 5) as $i) {
            $f(20251105, 6, "V$i", 'BERHASIL');
            $f($i === 5 ? 20261210 : 20261031, -1, "W$i", $i === 5 ? 'TERBUKA' : 'BERHASIL');
        }
        $db->table('fact_pelayanan_donor')->insert($baris);

        $db->table('fact_penyumbangan')->insert([
            ['id_penyumbangan' => 1, 'sk_waktu' => 20250310, 'sk_golongan' => 1, 'kunci_pendonor_berhasil' => 'P1', 'berhasil' => 1, 'gagal' => 0, 'volume_ml_berhasil' => 450],
            ['id_penyumbangan' => 2, 'sk_waktu' => 20251105, 'sk_golongan' => 1, 'kunci_pendonor_berhasil' => 'P1', 'berhasil' => 1, 'gagal' => 0, 'volume_ml_berhasil' => 450],
            ['id_penyumbangan' => 3, 'sk_waktu' => 20261030, 'sk_golongan' => 2, 'kunci_pendonor_berhasil' => 'P2', 'berhasil' => 1, 'gagal' => 0, 'volume_ml_berhasil' => 450],
            ['id_penyumbangan' => 4, 'sk_waktu' => 20261030, 'sk_golongan' => 1, 'kunci_pendonor_berhasil' => null, 'berhasil' => 0, 'gagal' => 1, 'volume_ml_berhasil' => 0],
        ]);
        $st = fn ($w, $k, $g, $stok, $min) => ['sk_waktu' => $w, 'sk_komponen' => $k, 'sk_golongan' => $g, 'stok_efektif' => $stok,
            'jumlah_minimum' => $min, 'flag_rendah' => $min === null ? null : (int) ($stok <= $min), 'jenis_baris' => 'REKONSTRUKSI_MODEL'];
        $db->table('fact_persediaan_harian')->insert([
            $st(20260915, 1, 1, 9, 3), $st(20261030, 1, 1, 3, 3), $st(20261031, 1, 1, 5, 3), $st(20261031, 1, 2, 1, null), $st(20261031, 2, 1, 2, 4),
        ]);
        $db->table('etl_run')->insert([
            ['job' => 'jb_demo_muat_penuh', 'selesai' => '2026-11-29 10:00:00', 'status' => 'SUKSES', 'n_f1' => 34, 'n_f4' => 4, 'n_f3' => 5, 'catatan' => 'rekonsiliasi lulus; DATA SINTETIS/DEMO'],
            ['job' => 'jb_demo_muat_penuh', 'selesai' => '2026-11-29 11:00:00', 'status' => 'GAGAL', 'n_f1' => 0, 'n_f4' => 0, 'n_f3' => 0, 'catatan' => 'uji'],
        ]);
    }
}
