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

    public function test_tahapan_pelayanan_dan_unit_darah_dibaca_dari_warehouse(): void
    {
        $this->buatDw();
        $res = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik')->assertOk();

        $p = $res->viewData('pelayanan');
        $this->assertSame([34, 33, 30, 30, 29, 28, 1, 1, 1, 1, 1],
            [$p['pendaftaran'], $p['pendonor_unik'], $p['hadir'], $p['diseleksi'], $p['layak'], $p['berhasil'], $p['gagal'],
                $p['dibatalkan'], $p['tidak_hadir'], $p['dihentikan'], $p['terbuka']]);
        // tahapan akhir + hasil lain menutup total pendaftaran
        $this->assertSame($p['pendaftaran'], $p['hadir'] + $p['dibatalkan'] + $p['tidak_hadir'] + $p['dihentikan'] + $p['terbuka']);
        // D2 (CB 1528, 1538, 1541): satu grafik tahapan, hanya tahap utama, tanpa batang "Menjalani seleksi"
        // persentase kecil di bawah batang = dari tahap sebelumnya (gaya sketsa final)
        $res->assertSeeInOrder(['Tahapan pelayanan donor',
            '34', 'Pendaftaran', '100% awal',
            '30', 'Hadir / check-in', '88,2% dari pendaftaran',
            '29', 'Lolos skrining', '96,7% dari yang hadir',
            '28', 'Donor berhasil', '96,6% dari yang lolos'], false);
        $res->assertDontSee('Dihentikan pada praseleksi kuesioner')->assertDontSee('Masih terjadwal (jadwal belum selesai)')->assertDontSee('Gagal saat pengambilan')->assertDontSee('Tidak lolos seleksi (ditunda atau ditolak)');
        $res->assertDontSee('Menjalani seleksi')->assertDontSee('Hasil akhir pendaftaran')->assertSee('Tahapan pelayanan donor</h3>', false);

        // penyebab tidak lolos seleksi (Y6 ditunda karena Hb)
        $this->assertSame([1, 0, 1, 0, 0, 0], [$p['ditunda'], $p['ditolak'], $p['sebab_hb'], $p['sebab_tekanan_darah'], $p['sebab_berat_badan'], $p['sebab_lain']]);
        $res->assertSee('Alasan belum memenuhi kriteria')->assertDontSee('pendaftaran yang tidak lolos')->assertSee('Kadar Hb di luar kriteria')
            ->assertDontSee('Penyebab tidak lolos seleksi')->assertDontSee('Satu alasan utama per kejadian');

        // F2 unit darah: status akhir per komponen (didistribusikan, kedaluwarsa, tidak lulus pelulusan); tepat satu status per unit
        $u = $res->viewData('unitDarah');
        $this->assertSame(['unit' => 4, 'didistribusikan' => 1, 'kedaluwarsa' => 1, 'ditolak' => 1, 'tersedia' => 0, 'menunggu' => 1, 'rata_hari' => 10.0],
            $u['komponen']['PRC']);
        $this->assertSame(['unit' => 2, 'didistribusikan' => 1, 'kedaluwarsa' => 0, 'ditolak' => 0, 'tersedia' => 1, 'menunggu' => 0, 'rata_hari' => 20.0],
            $u['komponen']['FFP']);
        $this->assertSame(['unit' => 6, 'didistribusikan' => 2, 'kedaluwarsa' => 1, 'tidak_lulus' => 1, 'belum_keluar' => 2], $u['total']);
        // jumlah orang per golongan (CB 1462): unit 1, 2, 6 milik k1 dan unit 4 milik k2 -> O+ 2 orang; unit 3, 5 milik k3 -> A+ 1 orang
        $this->assertSame([['label' => 'A+', 'unit' => 2, 'pendonor' => 1], ['label' => 'O+', 'unit' => 4, 'pendonor' => 2]], $u['golongan']);
        $res->assertSee('Jumlah pendonor setiap golongan darah')->assertDontSee('Jumlah unit per golongan darah');
        $res->assertSee('Stok Unit Darah')->assertDontSee('Pemakaian Unit Darah')->assertDontSee('Penyumbangan Darah');
        $res->assertSee('29 November 2026, 10.00 WIB')->assertDontSee('untuk demo');
        $res->assertDontSee('11.00'); // run GAGAL lebih baru tidak dipakai
    }

    public function test_bagian_atas_ringkas_tanpa_panel_teknis(): void
    {
        $this->buatDw();
        $res = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik')->assertOk();
        // revisi UI: filter pindah ke kepala halaman, ada tautan lompat ke empat bagian, tanpa judul filter dan tanpa meta bertitik tengah
        $res->assertSeeInOrder(['Analisis Donor', 'Data sintetis, diperbarui 29 November 2026, 10.00 WIB',
            'href="#persediaan"', 'href="#unit-darah"', 'href="#pelayanan"', 'href="#domisili"'], false);
        // urutan bagian: Persediaan, Periode Analisis (Tahun dan Rentang), Stok Unit Darah, Pelayanan Donor, Domisili
        $res->assertSeeInOrder(['id="persediaan"', 'Periode Analisis', 'Semua tahun', 'id="unit-darah"', 'id="pelayanan"', 'id="domisili"'], false);
        $res->assertDontSee('Pilih Periode dan Golongan Darah')->assertDontSee('Data sintetis ·');
        foreach (['Pembaruan Data Analisis', 'Informasi teknis', 'bukan data pendonor nyata', 'baca-saja', 'Baris dimuat', 'cube OLAP'] as $teks) {
            $res->assertDontSee($teks);
        }
        $this->assertNotNull($res->viewData('etl'), 'metadata pembaruan tetap dibaca dari etl_run');

        // penanda sintetis mengikuti metadata warehouse, bukan selalu tampil
        DB::connection('dw')->table('etl_run')->where('status', 'SUKSES')->update(['catatan' => 'rekonsiliasi lulus']);
        $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik')->assertOk()
            ->assertSee('Diperbarui 29 November 2026, 10.00 WIB')->assertDontSee('Data sintetis')
            // data asli: sel kosong berarti admin belum mengisi jumlah minimum, bukan tidak pernah didistribusikan
            ->assertSee('jumlah minimumnya belum ditetapkan admin')->assertDontSee('Tidak pernah didistribusikan');
    }

    public function test_halaman_analitik_tanpa_identitas_pendonor(): void
    {
        $this->buatDw();
        config(['udd.analitik_rincian_lengkap' => true]);
        $admin = $this->akun('ADMIN');
        foreach (['', '?level=kecamatan&induk=35.78', '?level=kelurahan&induk=35.78.03', '?tanggal=2026-10-31'] as $u) {
            $html = $this->actingAs($admin)->get('/admin/analitik'.$u)->assertOk()->getContent();
            // kunci pendonor (pseudonim di warehouse) tidak pernah dikirim ke halaman; tidak ada pola NIK 16 digit
            foreach (['P1', 'Y1', 'R1', 'S1', 'T1', 'kunci_pendonor'] as $k) {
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

    public function test_teks_halaman_tanpa_titik_koma_kutip_dan_kotak_badge(): void
    {
        $this->buatDw();
        foreach (['/admin/analitik?tanggal=2026-10-31', '/admin/analitik?tanggal=2026-10-31&level=kecamatan&induk=35.78'] as $u) {
            $html = $this->actingAs($this->akun('ADMIN'))->get($u)->assertOk()->getContent();
            $main = preg_replace('#<(style|script)\b.*?</\1>#s', '', $html);
            $awal = strpos($main, '<h1');
            $main = substr($main, $awal, strpos($main, '</main>', $awal) - $awal); // isi halaman saja, tanpa navigasi/footer
            $teks = html_entity_decode(strip_tags($main));
            $this->assertStringNotContainsString(';', $teks, "teks tampil tidak memakai titik koma ($u)");
            $this->assertStringNotContainsString('"', $teks, "teks tampil tidak memakai tanda kutip ($u)");
            $this->assertStringNotContainsString('status-badge', $main, "tanpa kotak badge ($u)");
        }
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
        $res->assertDontSee('Garis titik')->assertDontSee('stok-tanpa-ambang', false)->assertDontSee('Merah persediaan rendah')   // catatan warna dihapus (revisi sketsa)
            ->assertDontSee('Jumlah minimum belum ditetapkan')
            ->assertSee('<abbr title="Fresh Frozen Plasma">FFP</abbr>', false)
            ->assertDontSee('FFP - Fresh Frozen Plasma');
    }

    public function test_bahasa_halaman_tanpa_istilah_teknis_dan_tanpa_em_dash(): void
    {
        $this->buatDw();
        $html = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik?tanggal=2026-10-31')->assertOk()
            ->assertSee('Analisis Donor')->assertSee('Lihat rincian')
            ->assertDontSee('dihitung ulang dari riwayat unit darah')->assertSee('Persediaan Darah Harian')->assertDontSee('Persediaan Darah UDD')
            // istilah UDD: pendaftaran, orang, kehadiran, donor berhasil dibedakan
            ->assertSee('Jumlah pendaftaran donor</dt>', false)->assertSee('Jumlah pendonor</dt>', false)->assertDontSee('Jumlah pendonor yang mendaftar jadwal')
            ->assertDontSee('Tingkat kehadiran</dt>', false)->assertSee('Kantong darah terkumpul</dt>', false)->assertDontSee('Persentase keberhasilan donor</dt>', false)->assertSee('Hadir / check-in')
            ->assertDontSee('Tingkat pendaftaran yang berakhir dengan donor berhasil')->assertDontSee('Tingkat kehadiran pendonor (check-in)')
            ->assertSee('Total unit darah dibuat</dt>', false)->assertDontSee('Total unit per komponen darah</dt>', false)
            ->assertSee('Terdistribusi</dt>', false)->assertSee('Kedaluwarsa</dt>', false)->assertSee('Tidak lulus uji lab</dt>', false)
            ->assertDontSee('Tidak lulus pelulusan')
            ->assertSee('Permenkes 91/2015')
            ->getContent();
        foreach (['—', 'REKONSTRUKSI_MODEL', 'drill', 'distinct', '(F1', '(F2', '(F3', '(F4', 'Jenis baris', 'jb_demo', 'Pemesan', 'Hadir dan check-in', 'erbuang', 'ibuang'] as $istilah) {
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
        $this->assertSame(4, $res->viewData('unitDarah')['total']['unit']);
        $this->assertSame(3, $this->actingAs($admin)->get('/admin/analitik?tahun=2025')->viewData('unitDarah')['total']['unit']);

        $this->actingAs($admin)->get('/admin/analitik?tahun=abc')->assertSessionHasErrors('tahun');
        $this->actingAs($admin)->get('/admin/analitik?abo=X')->assertSessionHasErrors('abo');
        $this->actingAs($admin)->get('/admin/analitik?level=provinsi')->assertSessionHasErrors('level');
    }

    public function test_tren_membedakan_nol_bulan_berjalan_dan_bulan_mendatang(): void
    {
        $this->buatDw();
        $res = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik?tahun=2026')->assertOk();
        $tren = collect($res->viewData('trenPelayanan'))->keyBy('kunci');
        $this->assertSame(['lengkap', 0], [$tren[1]['status'], $tren[1]['pendonor']]);   // Jan 2026: 0 kejadian, bukan kosong
        $this->assertSame(['lengkap', 7], [$tren[10]['status'], $tren[10]['pendonor']]);   // 7 orang berbeda berhasil donor (10 pendaftaran)
        $this->assertSame('berjalan', $tren[11]['status']);                                // ETL 29 Nov 2026
        $this->assertSame(['akan_datang', null], [$tren[12]['status'], $tren[12]['pendonor']]); // setelah data diperbarui: belum ada data, tanpa batang

        // semua tahun: hanya per tahun (kunci tahun), tanpa pecahan bulan atau kuartal
        $semua = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik?per=bulan');   // per diabaikan tanpa tahun
        $tahunan = collect($semua->viewData('trenPelayanan'))->keyBy('kunci');
        $this->assertSame([2025, 2026], $tahunan->keys()->all());
        $this->assertSame([21, 'lengkap'], [$tahunan[2025]['pendonor'], $tahunan[2025]['status']]);
        $this->assertSame([7, 'berjalan'], [$tahunan[2026]['pendonor'], $tahunan[2026]['status']]);   // ETL 29 Nov 2026
        $this->assertArrayNotHasKey('hadir', $tahunan[2025]);   // D4: kehadiran sudah di tahapan, tidak diulang di grafik periode
        $semua->assertSee('Jumlah pendonor per tahun (2025 - 2026)')->assertSee('Semua tahun ditampilkan per tahun')
            ->assertDontSee('<select id="per" name="per"', false);   // pilihan "tampilkan per" terkunci

        // satu tahun per kuartal: empat batang Q1-Q4 tahun itu saja
        $kq = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik?tahun=2025&per=kuartal');
        $kuartal = collect($kq->viewData('trenPelayanan'))->keyBy('kunci');
        $this->assertSame([1, 2, 3, 4], $kuartal->keys()->all());
        $this->assertSame([12, 'lengkap'], [$kuartal[1]['pendonor'], $kuartal[1]['status']]);
        $this->assertSame([9, 'lengkap'], [$kuartal[4]['pendonor'], $kuartal[4]['status']]);
        $kq->assertSee('Jumlah pendonor per kuartal (2025)')->assertSee('Q1 2025')->assertDontSee('>Januari</text>', false);
        // per=tahun dengan satu tahun dipilih dianggap per bulan
        $this->assertCount(12, $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik?tahun=2025&per=tahun')->viewData('trenPelayanan'));

        // D4 (CB 1530, 1542): bar chart pendaftaran dengan angka; satu tahun dipilih lewat filter periode
        $perTahun = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik?abo=O');
        $perTahun->assertSee('Jumlah pendonor per tahun')->assertDontSee('Tren pendaftaran dan kehadiran')
            ->assertDontSee('href="#tren"', false) // tahun dipilih lewat filter di atas, sumbu grafik bukan tautan
            ->assertSee('class="angka-batang">21<', false)
            ->assertDontSee('Pilih tahun pada grafik')->assertDontSee('Tabel pendaftaran donor darah');
        $res->assertSee('Jumlah pendonor per bulan (2026)')
            ->assertDontSee('Kembali ke per tahun')
            ->assertSee('class="angka-batang">7<', false);
    }

    public function test_frekuensi_donor_berhasil_per_pendonor_dan_kelompoknya(): void
    {
        // D5 (CB 1527, 1536, 1537): berapa orang yang berhasil donor 0, 1, 2, ... kali; kelompok mengikuti contoh dosen
        $this->buatDw();
        $res = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik')->assertOk();
        $fr = $res->viewData('frekuensiDonor');
        $this->assertSame([0 => 6, 1 => 26, 2 => 1], $fr['distribusi']); // P1 berhasil 2025 dan 2026
        $this->assertSame(['Belum pernah donor berhasil' => 6, '1-5 kali' => 27, '6-10 kali' => 0, 'Lebih dari 10 kali' => 0], $fr['kelompok']);
        $this->assertSame($res->viewData('pelayanan')['pendonor_unik'], array_sum($fr['distribusi']));
        // satu batang per jumlah kali sampai jumlah terbesar yang ada (tanpa kelompok 6-10 atau lebih dari 10 yang belum bersumber)
        $res->assertSeeInOrder(['Berapa kali pendonor sudah donor', '1 kali', '26 orang', '2 kali', '1 orang',
            '1 dari 27 pendonor (3,7%) sudah donor lebih dari 1 kali'], false);
        $res->assertDontSee('3 kali donor berhasil')->assertDontSee('≥ 10 kali');
        $res->assertDontSee('1-5 kali')->assertDontSee('viz-legend-bawah', false);
        $res->assertDontSee('>0 kali<', false)->assertDontSee('Belum pernah donor berhasil'); // grafik hanya orang yang pernah berhasil donor
        $res->assertDontSee('Kelompok pendonor menurut frekuensi donor'); // kelompok jadi legenda grafik, bukan tabel kedua
        $res->assertDontSee('loyal');

        $resTh = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik?tahun=2025');
        $this->assertSame([0 => 2, 1 => 21], $resTh->viewData('frekuensiDonor')['distribusi']);
        // per tahun: hanya jumlah kali yang ada (2025: semua pendonor 1 kali)
        $resTh->assertSeeInOrder(['Berapa kali pendonor sudah donor', '1 kali', '21 orang'], false)->assertDontSee('2 kali donor berhasil');
    }

    public function test_persediaan_hanya_kartu_angka_dan_tabel_tanpa_panel_bulanan_atau_hampir_habis(): void
    {
        // sketsa final: persediaan = tiga kartu angka + satu tabel komponen x golongan; panel per bulan dan matriks hampir habis dihapus
        $this->buatDw();
        $res = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik')->assertOk();
        $res->assertDontSee('Persediaan per bulan')->assertDontSee('Darah yang paling sering hampir habis')->assertDontSee('Grafik batang persediaan');
        // kartu: stok tersedia 8 unit (FFP 6 + PRC 2), 1 dari 3 jenis darah (komponen x golongan) rendah: PRC O+, komponen paling sedikit PRC 2 unit
        $res->assertSee('summary-value nilai-rendah', false);   // stok rendah dan komponen paling sedikit merah saat ada yang rendah
        $res->assertSeeInOrder(['Stok tersedia', '8', 'unit', 'Stok rendah', '1 dari 3', 'Komponen paling sedikit', 'PRC', '2', 'unit',
            'Persediaan unit per komponen dan golongan darah'], false);
    }

    public function test_sebaran_wilayah_menggabungkan_kelompok_kecil_dan_menutup_inferensi(): void
    {
        $this->buatDw();
        $admin = $this->akun('ADMIN');
        config(['udd.analitik_rincian_lengkap' => false]); // perilaku bawaan / data nyata

        // domisili dibuka di semua kab/kota (Surabaya pertama, alamat belum tercatat terakhir)
        $res = $this->actingAs($admin)->get('/admin/analitik')->assertOk();
        $w = $res->viewData('wilayah');
        $this->assertSame(['Kota Surabaya' => 24, 'Kab. Sidoarjo' => 5, 'Belum terpetakan' => 5], collect($w['baris'])->pluck('pendaftaran', 'nama')->all());
        $this->assertSame([['Semua kabupaten/kota', 'kota', null]], $res->viewData('jalurWilayah'));
        $res->assertSeeInOrder(['Kota Surabaya', 'Kab. Sidoarjo', 'Alamat belum tercatat'])->assertDontSee('(pendaftaran lama)')
            ->assertDontSee('kota fokus')->assertDontSee('Jumlah pendonor antarbaris tidak dijumlahkan');
        // filter tahun ikut berlaku: jumlah pendaftaran semua kab/kota sama dengan pendaftaran di bagian Pelayanan Donor tahun itu
        $tahunan = $this->actingAs($admin)->get('/admin/analitik?tahun=2025')->assertOk();
        $this->assertSame($tahunan->viewData('pelayanan')['pendaftaran'], $tahunan->viewData('wilayah')['total']['pendaftaran']);
        $this->assertLessThan(34, $tahunan->viewData('wilayah')['total']['pendaftaran']);
        // tingkat cakupan lama lewat URL kembali ke daftar kab/kota
        $this->assertSame('kota', $this->actingAs($admin)->get('/admin/analitik?level=cakupan')->viewData('filter')['level']);

        // kecamatan Kota Surabaya: Gubeng (2 pendonor) kecil -> digabung bersama wilayah terkecil berikutnya (Tenggilis, 6)
        $res = $this->actingAs($admin)->get('/admin/analitik?level=kecamatan&induk=35.78')->assertOk();
        $w = $res->viewData('wilayah');
        $this->assertSame(['Rungkut'], array_column($w['baris'], 'nama'));
        $this->assertSame(['jumlah_wilayah' => 2, 'pendaftaran' => 8, 'pendonor_unik' => 8, 'berhasil' => 8], $w['gabungan']);
        $this->assertSame([['Semua kabupaten/kota', 'kota', null], ['Kota Surabaya', 'kecamatan', '35.78']], $res->viewData('jalurWilayah'));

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

        $this->actingAs($admin)->get('/admin/analitik?tanggal=2026-10-29')->assertOk()
            ->assertViewHas('persediaan', [])->assertSee('Data persediaan untuk tanggal ini tidak tersedia');
    }

    public function test_profil_pendaftar_per_kelompok_umur_5_tahunan_dan_jenis_kelamin(): void
    {
        $this->buatDw();
        $res = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik?tahun=2025')->assertOk();
        $p = $res->viewData('profil');
        // semua 11 kelompok 5 tahunan tampil berurutan, termasuk yang kosong (0)
        $this->assertSame(['17-19', '20-24', '25-29', '30-34', '35-39', '40-44', '45-49', '50-54', '55-59', '60-64', '65+'], array_keys($p));
        $this->assertSame(['pendaftaran' => 0, 'pendonor' => 0, 'berhasil' => 0], $p['17-19']['Laki-laki']);
        $this->assertSame(['pendaftaran' => 12, 'pendonor' => 12, 'berhasil' => 12], $p['20-24']['Laki-laki']);
        $this->assertSame(['pendaftaran' => 6, 'pendonor' => 4, 'berhasil' => 4], $p['20-24']['Perempuan']);
        $this->assertSame(5, $p['65+']['Perempuan']['pendaftaran']);           // filter tahun: hanya 2025
        // tabel rincian: pendaftaran sama dengan grafik, pendonor = orang yang berhasil donor, tanpa kolom seleksi ditunda
        // grafik: jumlah pendonor (orang), tanpa tabel rincian
        $res->assertSee('Umur dan jenis kelamin pendonor')->assertSee('20-24 tahun, Perempuan: 4 orang')->assertDontSee('Rincian per kelompok umur');
        $res->assertSee('Grafik batang jumlah pendonor (orang) per kelompok umur')
            ->assertSee('Permenkes 91/2015 hlm. 56')->assertDontSee('25-34');  // kelompok lebar tanpa sumber tidak ditampilkan
    }

    public function test_tampilan_ringkas_tanpa_tabel_berulang_dan_catatan_di_satu_panel(): void
    {
        // revisi UI 8 Des 2026 (CB 1528, 1539, 1540, 1542; arahan pemilik): tabel hanya untuk isi yang tidak ada di grafik,
        // deskripsi bagian dihapus, catatan metode dan sumber aturan dikumpulkan di satu panel tertutup di akhir halaman
        $this->buatDw();
        $res = $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik?tanggal=2026-10-31')->assertOk();
        foreach (['Pendaftaran jadwal donor dan tahapan yang dilalui', 'Unit komponen darah yang dibuat dari donor berhasil',
            'Gunakan tautan rincian untuk turun', 'Jumlah persediaan per jenis komponen dan golongan darah pada tanggal',
            'Tahun berlaku untuk Pelayanan Donor', 'Tabel pendonor dan unit darah per golongan', 'Sebaran Pendonor Berdasarkan Domisili',
            'Persediaan Darah Berdasarkan Riwayat Unit', 'Masih tersedia atau menunggu pelulusan', 'Persentase kedaluwarsa'] as $teks) {
            $res->assertDontSee($teks);
        }
        // kartu: angka pembagi ditulis kecil di bawah persentase
        $res->assertSeeInOrder(['Jumlah pendaftaran donor', 'kali', 'Jumlah pendonor', 'orang', 'Kantong darah terkumpul', '28', 'kantong', '82,4% dari pendaftaran']);
        // lima kotak unit darah: dibuat dan empat status (berjumlah 100% dari total unit)
        $res->assertSeeInOrder(['Total unit darah dibuat', '6', 'unit', 'Terdistribusi', '2', '33,3% dari total unit', 'Kedaluwarsa', '1', '16,7% dari total unit',
            'Tidak lulus uji lab', '1', '16,7% dari total unit', 'Belum terdistribusi', '2', '33,3% dari total unit'], false);
        $res->assertSee('color: #4b9478', false)->assertSee('--c:#4b9478', false);   // angka berwarna sama dengan batang status
        $res->assertSee('Domisili Pendonor');
        // keterangan lingkup di samping judul bagian dihapus
        foreach (['Semua periode, semua golongan', 'Seluruh periode</span>'] as $teks) {
            $res->assertDontSee($teks, false);
        }
        // dropdown golongan hanya di bagian Stok Unit Darah
        $res->assertSeeInOrder(['Stok Unit Darah', 'Golongan darah', 'Semua golongan', 'Status unit per komponen'], false);
        $this->assertSame(1, substr_count($res->getContent(), 'id="abo"'));
        // golongan: jumlah pendonor (orang), bukan jumlah unit
        $gol = collect($res->viewData('unitDarah')['golongan'])->keyBy('label');
        $res->assertSeeInOrder(['Jumlah pendonor setiap golongan darah', 'A+', $gol['A+']['pendonor'].' orang', 'O+', $gol['O+']['pendonor'].' orang'], false);
        $res->assertDontSee('Jumlah unit per golongan darah');
        // status unit: rincian muncul sebagai tooltip pada segmen, tanpa tabel terpisah
        $res->assertSee('Terdistribusi')->assertSee('Belum terdistribusi')->assertSee('class="tip"', false)
            ->assertSee('1 unit (25,0%)')->assertDontSee('hari sampai terdistribusi')->assertDontSee('Jumlah unit per status')->assertDontSee('Rata-rata hari sampai didistribusikan');
        // panel catatan di akhir, memuat sumber aturan yang dipindah dari bawah grafik
        $html = $res->getContent();
        $panel = strpos($html, 'class="catatan-data"');
        $this->assertNotFalse($panel, 'panel catatan data ada');
        foreach (['Permenkes 91/2015 hlm. 56-57', 'Permenkes 91/2015 hlm. 36', 'Permenkes 91/2015 hlm. 56', 'Permenkes 91/2015 hlm. 64',
            'Permenkes 91/2015 hlm. 191-192', 'Volume data sintetis kecil', 'dihitung terhadap tahap sebelumnya'] as $teks) {
            $pos = strpos($html, $teks);
            $this->assertNotFalse($pos, "$teks ada");
            $this->assertGreaterThan($panel, $pos, "$teks berada di panel catatan");
        }
        $this->assertSame(1, substr_count($html, 'Permenkes 91/2015 hlm. 56-57'), 'sumber tidak diulang');
    }

    public function test_warehouse_tidak_tersedia_tidak_500(): void
    {
        config(['database.connections.dw' => ['driver' => 'sqlite', 'database' => storage_path('tidak-ada/dw.sqlite'), 'prefix' => '']]);
        DB::purge('dw');
        $this->actingAs($this->akun('ADMIN'))->get('/admin/analitik')->assertOk()
            ->assertSee('Data analisis sedang tidak dapat dibaca')->assertViewHas('tersedia', false)
            ->assertSee('seleksi, pengambilan darah, dan persediaan')->assertDontSee('penyumbangan');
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
     *  Rungkut Kidul P1-P6 2025-03 berhasil + P1 2026-10 berhasil | Kalirungkut Y1-Y4 berhasil, Y5 gagal, Y6 tidak layak (2025-11)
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
        $s->create('dim_profil', function (Blueprint $t) {
            $t->integer('sk_profil')->primary(); $t->string('kelompok_5'); $t->tinyInteger('urut_5'); $t->string('jenis_kelamin');
        });
        $s->create('dim_komponen', function (Blueprint $t) {
            $t->integer('sk_komponen')->primary(); $t->string('kode_komponen'); $t->string('nama_komponen');
        });
        $s->create('fact_pelayanan_donor', function (Blueprint $t) {
            $t->bigInteger('id_pendaftaran')->primary(); $t->integer('sk_waktu'); $t->integer('sk_wilayah'); $t->integer('sk_profil'); $t->string('kunci_pendonor');
            foreach (['status_final', 'jumlah_pendaftaran', 'dibatalkan', 'tidak_hadir', 'dihentikan_praseleksi', 'checkin', 'diseleksi',
                'seleksi_layak', 'penyumbangan_berhasil', 'penyumbangan_gagal', 'seleksi_ditunda', 'seleksi_ditolak', 'sebab_hb',
                'sebab_tekanan_darah', 'sebab_berat_badan', 'sebab_lain'] as $k) {
                $t->tinyInteger($k);
            }
            $t->integer('volume_ml_berhasil');
        });
        $s->create('fact_unit_darah', function (Blueprint $t) {
            $t->bigInteger('id_unit')->primary(); $t->integer('sk_waktu'); $t->integer('sk_komponen'); $t->integer('sk_golongan'); $t->char('kunci_pendonor', 36);
            foreach (['jumlah_unit', 'menunggu_pelulusan', 'ditolak_pelulusan', 'didistribusikan', 'kedaluwarsa', 'tersedia'] as $k) {
                $t->tinyInteger($k);
            }
            $t->integer('hari_sampai_distribusi')->nullable();
        });
        $s->create('fact_persediaan_harian', function (Blueprint $t) {
            $t->integer('sk_waktu'); $t->integer('sk_komponen'); $t->integer('sk_golongan'); $t->integer('stok_efektif');
            $t->integer('jumlah_minimum')->nullable(); $t->tinyInteger('flag_rendah')->nullable(); $t->string('jenis_baris');
        });
        $s->create('etl_run', function (Blueprint $t) {
            $t->id(); $t->string('job'); $t->dateTime('selesai'); $t->string('status');
            $t->integer('n_f1'); $t->integer('n_f2'); $t->integer('n_f3'); $t->string('catatan');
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

        $k5 = ['17-19', '20-24', '25-29', '30-34', '35-39', '40-44', '45-49', '50-54', '55-59', '60-64', '65+'];
        foreach ($k5 as $i => $k) {
            foreach ([1 => 'Laki-laki', 2 => 'Perempuan'] as $j => $jk) {
                $db->table('dim_profil')->insert(['sk_profil' => ($i + 1) * 10 + $j, 'kelompok_5' => $k, 'urut_5' => $i + 1, 'jenis_kelamin' => $jk]);
            }
        }
        // profil: P/U = 20-24 L (21), Q = 20-24 P (22), lainnya = 65+ P (112)
        $profil = fn ($kunci) => ['P' => 21, 'U' => 21, 'Y' => 22][$kunci[0]] ?? 112;

        $hasil = [
            'BERHASIL' => [1, 0, 0, 0, 1, 1, 1, 1, 0], 'GAGAL' => [1, 0, 0, 0, 1, 1, 1, 0, 1], 'TIDAK_LAYAK' => [1, 0, 0, 0, 1, 1, 0, 0, 0],
            'BATAL' => [1, 1, 0, 0, 0, 0, 0, 0, 0], 'TIDAK_HADIR' => [1, 0, 1, 0, 0, 0, 0, 0, 0], 'HENTI' => [1, 0, 0, 1, 0, 0, 0, 0, 0],
            'TERBUKA' => [0, 0, 0, 0, 0, 0, 0, 0, 0],
        ];
        $id = 0;
        $baris = [];
        $f = function ($w, $wil, $kunci, $h) use (&$id, &$baris, $hasil, $profil) {
            $v = $hasil[$h];
            $baris[] = ['id_pendaftaran' => ++$id, 'sk_waktu' => $w, 'sk_wilayah' => $wil, 'sk_profil' => $profil($kunci), 'kunci_pendonor' => $kunci, 'jumlah_pendaftaran' => 1,
                'status_final' => $v[0], 'dibatalkan' => $v[1], 'tidak_hadir' => $v[2], 'dihentikan_praseleksi' => $v[3], 'checkin' => $v[4],
                'diseleksi' => $v[5], 'seleksi_layak' => $v[6], 'penyumbangan_berhasil' => $v[7], 'penyumbangan_gagal' => $v[8], 'volume_ml_berhasil' => $v[7] * 350,
                'seleksi_ditunda' => (int) ($h === 'TIDAK_LAYAK'), 'seleksi_ditolak' => 0, 'sebab_hb' => (int) ($h === 'TIDAK_LAYAK'),
                'sebab_tekanan_darah' => 0, 'sebab_berat_badan' => 0, 'sebab_lain' => 0];
        };
        foreach (range(1, 6) as $i) {
            $f(20250310, 1, "P$i", 'BERHASIL');
            $f(20250310, 7, "U$i", 'BERHASIL');
            $f(20251105, 2, "Y$i", $i <= 4 ? 'BERHASIL' : ($i === 5 ? 'GAGAL' : 'TIDAK_LAYAK'));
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

        // unit: komponen 1 FFP / 2 PRC, golongan 1 O+ / 2 A+; status: D didistribusikan, K kedaluwarsa, T ditolak, S tersedia, M menunggu
        $unit = fn ($id, $w, $k, $g, $st, $hari = null, $kunci = 'k1') => ['id_unit' => $id, 'sk_waktu' => $w, 'sk_komponen' => $k, 'sk_golongan' => $g, 'kunci_pendonor' => $kunci, 'jumlah_unit' => 1,
            'didistribusikan' => (int) ($st === 'D'), 'kedaluwarsa' => (int) ($st === 'K'), 'ditolak_pelulusan' => (int) ($st === 'T'),
            'tersedia' => (int) ($st === 'S'), 'menunggu_pelulusan' => (int) ($st === 'M'), 'hari_sampai_distribusi' => $hari];
        $db->table('fact_unit_darah')->insert([
            $unit(1, 20250310, 2, 1, 'D', 10), $unit(2, 20250310, 1, 1, 'D', 20), $unit(3, 20251105, 2, 2, 'K', null, 'k3'),
            $unit(4, 20261030, 2, 1, 'T', null, 'k2'), $unit(5, 20261030, 1, 2, 'S', null, 'k3'), $unit(6, 20261031, 2, 1, 'M'),
        ]);
        $st = fn ($w, $k, $g, $stok, $min) => ['sk_waktu' => $w, 'sk_komponen' => $k, 'sk_golongan' => $g, 'stok_efektif' => $stok,
            'jumlah_minimum' => $min, 'flag_rendah' => $min === null ? null : (int) ($stok <= $min), 'jenis_baris' => 'REKONSTRUKSI_MODEL'];
        $db->table('fact_persediaan_harian')->insert([
            $st(20260915, 1, 1, 9, 3), $st(20261030, 1, 1, 3, 3), $st(20261031, 1, 1, 5, 3), $st(20261031, 1, 2, 1, null), $st(20261031, 2, 1, 2, 4),
        ]);
        $db->table('etl_run')->insert([
            ['job' => 'jb_demo_muat_penuh', 'selesai' => '2026-11-29 10:00:00', 'status' => 'SUKSES', 'n_f1' => 34, 'n_f2' => 6, 'n_f3' => 5, 'catatan' => 'rekonsiliasi lulus; DATA SINTETIS/DEMO'],
            ['job' => 'jb_demo_muat_penuh', 'selesai' => '2026-11-29 11:00:00', 'status' => 'GAGAL', 'n_f1' => 0, 'n_f2' => 0, 'n_f3' => 0, 'catatan' => 'uji'],
        ]);
    }
}
