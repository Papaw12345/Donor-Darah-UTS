<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\JadwalPelayanan;
use App\Models\JawabanKuesioner;
use App\Models\KuesionerPradonasi;
use App\Models\PemesananDonor;
use App\Models\Pendonor;
use App\Models\PertanyaanKuesioner;
use App\Models\Petugas;
use App\Models\SeleksiDonor;
use App\Support\PendonorDonorBerikutnyaCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// S1: DITUNDA = penolakan sementara, DITOLAK = penolakan permanen (Permenkes 91/2015 Lampiran hlm. 54 G, hlm. 55).
class S1PenolakanPermanenTest extends TestCase
{
    use RefreshDatabase;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-09-16 03:00:00', 'UTC'));
    }

    public function test_pendonor_ditolak_tidak_dapat_mendaftar_jadwal(): void
    {
        $pendonor = $this->pendonor();
        $this->seleksiLama($pendonor, 'DITOLAK');
        $jadwalBaru = $this->jadwal(['tanggal' => '2026-12-20']);

        $this->actingAs($pendonor->akun)
            ->post(route('pendonor.pemesanan.store', $jadwalBaru))
            ->assertSessionHasErrors(['pemesanan' => 'Pendonor dengan penolakan permanen tidak dapat mendaftar jadwal donor.']);

        $this->assertSame(0, PemesananDonor::where('id_jadwal', $jadwalBaru->id_jadwal)->count());
    }

    public function test_pendonor_ditunda_tetap_dapat_mendaftar_jadwal(): void
    {
        $pendonor = $this->pendonor();
        $this->seleksiLama($pendonor, 'DITUNDA');
        $jadwalBaru = $this->jadwal(['tanggal' => '2026-12-20']);

        $this->actingAs($pendonor->akun)
            ->post(route('pendonor.pemesanan.store', $jadwalBaru))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, PemesananDonor::where('id_jadwal', $jadwalBaru->id_jadwal)->count());
    }

    public function test_kalkulator_menandai_penolakan_permanen(): void
    {
        $pendonor = $this->pendonor();
        $this->seleksiLama($pendonor, 'DITOLAK');

        $info = app(PendonorDonorBerikutnyaCalculator::class)->calculate($pendonor);

        $this->assertTrue($info['ditolak_permanen']);
        $this->assertFalse($info['dapat_mencoba_sekarang']);
    }

    public function test_seleksi_ditolak_membatalkan_agenda_lain_yang_masih_terjadwal(): void
    {
        $petugas = $this->petugas();
        $pendonor = $this->pendonor();
        $hariIni = $this->pemesanan($pendonor, $this->jadwal(), 'CHECK_IN');
        $this->kuesionerTerjawab($hariIni);
        $nanti = $this->pemesanan($pendonor, $this->jadwal(['tanggal' => '2026-12-20']), 'TERJADWAL');
        $kuesionerNanti = KuesionerPradonasi::create([
            'id_pemesanan' => $nanti->id_pemesanan,
            'waktu_pengisian' => '2026-09-16 07:40:00',
            'status_tinjauan' => 'MENUNGGU_TINJAUAN',
        ]);

        $this->actingAs($petugas->akun)
            ->post(route('petugas.seleksi.store', $hariIni), [
                'berat_badan' => '60', 'tekanan_sistolik' => 120, 'tekanan_diastolik' => 80,
                'denyut_nadi' => 72, 'suhu_tubuh' => '36.7', 'kadar_hb' => '13.5',
                'hasil_pemeriksaan_kesehatan' => 'Riwayat penyakit menetap.',
                'keputusan_seleksi' => 'DITOLAK', 'alasan_keputusan' => 'Penolakan permanen.',
                'id_golongan_darah' => \App\Models\GolonganDarah::create(['abo' => 'O', 'rhesus' => 'POSITIF'])->id_golongan_darah,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('SELESAI', $hariIni->fresh()->status_pemesanan);
        $this->assertSame('DIBATALKAN', $nanti->fresh()->status_pemesanan);
        $this->assertSame('DIBATALKAN', $kuesionerNanti->fresh()->status_tinjauan);
    }

    public function test_halaman_donor_berikutnya_menjelaskan_penolakan_permanen(): void
    {
        $pendonor = $this->pendonor();
        $this->seleksiLama($pendonor, 'DITOLAK');

        $this->actingAs($pendonor->akun)
            ->get(route('pendonor.donor-berikutnya.index'))
            ->assertOk()
            ->assertSee('penolakan permanen');
    }

    public function test_form_seleksi_memakai_istilah_permenkes(): void
    {
        $petugas = $this->petugas();
        $pemesanan = $this->pemesanan($this->pendonor(), $this->jadwal(), 'CHECK_IN');
        $this->kuesionerTerjawab($pemesanan);

        $this->actingAs($petugas->akun)
            ->get(route('petugas.seleksi.show', $pemesanan))
            ->assertOk()
            ->assertSee('Ditunda (penolakan sementara)')
            ->assertSee('Ditolak (penolakan permanen)');
    }

    private function akun(string $peran): Akun
    {
        $n = ++$this->urut;

        return Akun::create([
            'email' => "s1-{$n}@example.test",
            'password_hash' => 'test-password-hash',
            'peran' => $peran,
            'status_akun' => 'AKTIF',
        ]);
    }

    private function petugas(): Petugas
    {
        $akun = $this->akun('PETUGAS');

        return Petugas::create([
            'id_akun' => $akun->id_akun,
            'nomor_petugas' => 'S1-'.$this->urut,
            'nama_petugas' => 'Petugas '.$this->urut,
        ]);
    }

    private function pendonor(): Pendonor
    {
        $akun = $this->akun('PENDONOR');

        return Pendonor::create([
            'id_akun' => $akun->id_akun,
            'nik' => str_pad((string) $this->urut, 16, '0', STR_PAD_LEFT),
            'nomor_donor' => 'DNR-S1-'.$this->urut,
            'nama_lengkap' => 'Pendonor '.$this->urut,
            'jenis_kelamin' => 'LAKI_LAKI',
            'tanggal_lahir' => '1995-01-01',
            'tempat_lahir' => 'Surabaya',
            'alamat' => 'Alamat uji',
            'nomor_telepon' => '0819'.str_pad((string) $this->urut, 8, '0', STR_PAD_LEFT),
        ]);
    }

    private function jadwal(array $ubah = []): JadwalPelayanan
    {
        return JadwalPelayanan::create(array_merge([
            'tanggal' => '2026-09-16',
            'jam_mulai' => '08:00',
            'jam_selesai' => '12:00',
            'kapasitas' => 10,
            'status_jadwal' => 'DIBUKA',
        ], $ubah));
    }

    private function pemesanan(Pendonor $pendonor, JadwalPelayanan $jadwal, string $status): PemesananDonor
    {
        return PemesananDonor::create([
            'id_pendonor' => $pendonor->id_pendonor,
            'id_jadwal' => $jadwal->id_jadwal,
            'waktu_pemesanan' => '2026-09-15 09:00:00',
            'kode_checkin' => 'UDD-'.str_pad(dechex(++$this->urut), 12, '0', STR_PAD_LEFT),
            'waktu_checkin' => $status === 'TERJADWAL' ? null : '2026-09-16 08:00:00',
            'status_pemesanan' => $status,
        ]);
    }

    private function kuesionerTerjawab(PemesananDonor $pemesanan): void
    {
        $kuesioner = KuesionerPradonasi::create(['id_pemesanan' => $pemesanan->id_pemesanan, 'waktu_pengisian' => '2026-09-16 07:30:00']);
        $pertanyaan = PertanyaanKuesioner::create([
            'teks_pertanyaan' => 'Pertanyaan S1 '.(++$this->urut),
            'jenis_jawaban' => 'YA_TIDAK',
            'urutan' => $this->urut,
            'status_aktif' => true,
        ]);
        JawabanKuesioner::create([
            'id_kuesioner' => $kuesioner->id_kuesioner,
            'id_pertanyaan' => $pertanyaan->id_pertanyaan,
            'jawaban' => 'TIDAK',
        ]);
    }

    private function seleksiLama(Pendonor $pendonor, string $keputusan): SeleksiDonor
    {
        $pemesanan = $this->pemesanan($pendonor, $this->jadwal(['tanggal' => '2026-06-01']), 'SELESAI');

        return SeleksiDonor::create([
            'id_pemesanan' => $pemesanan->id_pemesanan,
            'id_petugas' => $this->petugas()->id_petugas,
            'waktu_seleksi' => '2026-06-01 02:00:00',
            'berat_badan' => '60',
            'tekanan_sistolik' => 120,
            'tekanan_diastolik' => 80,
            'denyut_nadi' => 72,
            'suhu_tubuh' => '36.7',
            'kadar_hb' => '11.0',
            'keputusan_seleksi' => $keputusan,
            'alasan_keputusan' => 'Uji S1',
        ]);
    }
}
