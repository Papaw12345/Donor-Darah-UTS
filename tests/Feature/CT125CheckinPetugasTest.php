<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\JadwalPelayanan;
use App\Models\JawabanKuesioner;
use App\Models\KuesionerPradonasi;
use App\Models\PemesananDonor;
use App\Models\Pendonor;
use App\Models\Penyumbangan;
use App\Models\PertanyaanKuesioner;
use App\Models\Petugas;
use App\Models\SeleksiDonor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// C-T1: daftar pendaftaran hari ini + cari nomor donor/NIK/nama, agar check-in tidak bergantung pada kode saja.
// C-T2: NIK (disamarkan) dan tanggal lahir untuk dicocokkan dengan KTP.
// C-T5: riwayat donor (jumlah berhasil, terakhir, pernah ditunda) seperti formulir PMI.
class CT125CheckinPetugasTest extends TestCase
{
    use RefreshDatabase;

    private int $urut = 0;

    private Petugas $petugas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-09-16 02:00:00', 'UTC'));
        $akun = $this->akun('PETUGAS');
        $this->petugas = Petugas::create(['id_akun' => $akun->id_akun, 'nomor_petugas' => 'CT-1', 'nama_petugas' => 'Petugas CT']);
    }

    public function test_check_in_menampilkan_pendaftaran_hari_ini_saja(): void
    {
        $hariIni = $this->jadwal('2026-09-16');
        $siti = $this->pendonor('Siti Aminah', 'DNR-000011', '3578010101900011');
        $budi = $this->pendonor('Budi Santoso', 'DNR-000012', '3578010101900012');
        $lain = $this->pendonor('Pendonor Besok', 'DNR-000013', '3578010101900013');
        $this->pemesanan($siti, $hariIni, 'UDD-0000000000A1');
        $this->pemesanan($budi, $hariIni, null);
        $this->pemesanan($lain, $this->jadwal('2026-09-17'), 'UDD-0000000000A3');

        $this->actingAs($this->petugas->akun)
            ->get(route('petugas.check-in.index'))
            ->assertOk()
            ->assertSee('Pendaftaran Hari Ini')
            ->assertSee('Siti Aminah')
            ->assertSee('Budi Santoso')
            ->assertSee('Kuesioner belum diisi')
            ->assertSee(route('petugas.check-in.index', ['kode_checkin' => 'UDD-0000000000A1']), false)
            ->assertDontSee('Pendonor Besok');
    }

    public function test_cari_dengan_nomor_donor_nik_atau_nama(): void
    {
        $hariIni = $this->jadwal('2026-09-16');
        $this->pemesanan($this->pendonor('Siti Aminah', 'DNR-000011', '3578010101900011'), $hariIni, 'UDD-0000000000A1');
        $this->pemesanan($this->pendonor('Budi Santoso', 'DNR-000012', '3578010101900012'), $hariIni, 'UDD-0000000000A2');

        foreach (['DNR-000011', '3578010101900011', 'siti'] as $kunci) {
            $this->actingAs($this->petugas->akun)
                ->get(route('petugas.check-in.index', ['cari' => $kunci]))
                ->assertOk()
                ->assertSee('Siti Aminah')
                ->assertDontSee('Budi Santoso');
        }
    }

    public function test_data_kunjungan_menampilkan_identitas_dan_riwayat_donor(): void
    {
        $siti = $this->pendonor('Siti Aminah', 'DNR-000011', '3578010101900011');
        $this->riwayat($siti, '2026-03-02', 'LAYAK', 'BERHASIL');
        $this->riwayat($siti, '2026-05-04', 'LAYAK', 'BERHASIL');
        $this->riwayat($siti, '2026-07-06', 'DITUNDA', null);
        $this->pemesanan($siti, $this->jadwal('2026-09-16'), 'UDD-0000000000A1');

        $this->actingAs($this->petugas->akun)
            ->get(route('petugas.check-in.index', ['kode_checkin' => 'UDD-0000000000A1']))
            ->assertOk()
            ->assertSee('************0011')
            ->assertDontSee('3578010101900011')
            ->assertSee('01-01-1990 (36 tahun)')
            ->assertSee('Donor berhasil sebelumnya')
            ->assertSee('2 kali')
            ->assertSee('04-05-2026')
            ->assertSee('1 kali ditunda');
    }

    public function test_halaman_seleksi_menampilkan_riwayat_donor(): void
    {
        $siti = $this->pendonor('Siti Aminah', 'DNR-000011', '3578010101900011');
        $this->riwayat($siti, '2026-05-04', 'LAYAK', 'BERHASIL');
        $pemesanan = $this->pemesanan($siti, $this->jadwal('2026-09-16'), 'UDD-0000000000A1', 'CHECK_IN');
        $this->kuesionerTerjawab($pemesanan);

        $this->actingAs($this->petugas->akun)
            ->get(route('petugas.seleksi.show', $pemesanan))
            ->assertOk()
            ->assertSee('Donor berhasil sebelumnya')
            ->assertSee('1 kali')
            ->assertSee('04-05-2026');
    }

    private function riwayat(Pendonor $pendonor, string $tanggal, string $keputusan, ?string $hasil): void
    {
        $pemesanan = $this->pemesanan($pendonor, $this->jadwal($tanggal), null, 'SELESAI');
        $seleksi = SeleksiDonor::create([
            'id_pemesanan' => $pemesanan->id_pemesanan, 'id_petugas' => $this->petugas->id_petugas, 'waktu_seleksi' => $tanggal.' 08:30:00',
            'berat_badan' => 60, 'tekanan_sistolik' => 120, 'tekanan_diastolik' => 80, 'denyut_nadi' => 72, 'suhu_tubuh' => 36.6,
            'kadar_hb' => $keputusan === 'LAYAK' ? 13.5 : 11.5, 'keputusan_seleksi' => $keputusan, 'alasan_keputusan' => $keputusan === 'LAYAK' ? null : 'Hb rendah',
        ]);
        if ($hasil !== null) {
            Penyumbangan::create([
                'id_seleksi' => $seleksi->id_seleksi, 'id_petugas_pencatat' => $this->petugas->id_petugas,
                'waktu_pengambilan' => $tanggal.' 09:00:00', 'volume_ml' => 350, 'hasil_penyumbangan' => $hasil,
            ]);
        }
    }

    private function kuesionerTerjawab(PemesananDonor $pemesanan): void
    {
        $kuesioner = KuesionerPradonasi::create(['id_pemesanan' => $pemesanan->id_pemesanan, 'waktu_pengisian' => '2026-09-16 07:30:00']);
        $pertanyaan = PertanyaanKuesioner::create(['teks_pertanyaan' => 'Sehat?', 'jenis_jawaban' => 'YA_TIDAK', 'urutan' => 1, 'status_aktif' => true]);
        JawabanKuesioner::create(['id_kuesioner' => $kuesioner->id_kuesioner, 'id_pertanyaan' => $pertanyaan->id_pertanyaan, 'jawaban' => 'YA']);
    }

    private function jadwal(string $tanggal): JadwalPelayanan
    {
        return JadwalPelayanan::create(['tanggal' => $tanggal, 'jam_mulai' => '08:00', 'jam_selesai' => '12:00', 'kapasitas' => 20, 'status_jadwal' => 'DIBUKA']);
    }

    private function pemesanan(Pendonor $pendonor, JadwalPelayanan $jadwal, ?string $kode, string $status = 'TERJADWAL'): PemesananDonor
    {
        return PemesananDonor::create([
            'id_pendonor' => $pendonor->id_pendonor, 'id_jadwal' => $jadwal->id_jadwal, 'waktu_pemesanan' => '2026-01-01 07:00:00',
            'kode_checkin' => $kode, 'waktu_checkin' => $status === 'CHECK_IN' ? '2026-09-16 08:05:00' : null, 'status_pemesanan' => $status,
        ]);
    }

    private function pendonor(string $nama, string $nomor, string $nik): Pendonor
    {
        $akun = $this->akun('PENDONOR');

        return Pendonor::create([
            'id_akun' => $akun->id_akun, 'nik' => $nik, 'nomor_donor' => $nomor, 'nama_lengkap' => $nama,
            'jenis_kelamin' => 'PEREMPUAN', 'tanggal_lahir' => '1990-01-01', 'tempat_lahir' => 'Surabaya',
            'alamat' => 'Alamat uji', 'nomor_telepon' => '0812'.str_pad((string) $this->urut, 8, '0', STR_PAD_LEFT),
        ]);
    }

    private function akun(string $peran): Akun
    {
        $n = ++$this->urut;

        return Akun::create(['email' => "ct-{$n}@example.test", 'password_hash' => 'x', 'peran' => $peran, 'status_akun' => 'AKTIF']);
    }
}
