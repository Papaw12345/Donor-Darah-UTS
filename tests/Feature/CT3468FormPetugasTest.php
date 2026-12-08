<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\GolonganDarah;
use App\Models\JadwalPelayanan;
use App\Models\JawabanKuesioner;
use App\Models\KuesionerPradonasi;
use App\Models\PemesananDonor;
use App\Models\Pendonor;
use App\Models\PertanyaanKuesioner;
use App\Models\Petugas;
use App\Models\SeleksiDonor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// C-T3: batas normal seleksi tampil di form (Permenkes 91/2015 Lampiran hlm. 53 F).
// C-T4: hasil pemeriksaan kesehatan opsional. C-T6 + V3: waktu pengambilan terisi otomatis, tidak boleh
// sebelum check-in atau di masa depan. C-T8: tandai tidak hadir untuk semua pendaftaran satu jadwal.
class CT3468FormPetugasTest extends TestCase
{
    use RefreshDatabase;

    private int $urut = 0;

    private Petugas $petugas;

    protected function setUp(): void
    {
        parent::setUp();

        // 2026-09-16 10:30 WIB
        $this->travelTo(CarbonImmutable::parse('2026-09-16 03:30:00', 'UTC'));
        $akun = $this->akun('PETUGAS');
        $this->petugas = Petugas::create(['id_akun' => $akun->id_akun, 'nomor_petugas' => 'F-1', 'nama_petugas' => 'Petugas F']);
    }

    public function test_form_seleksi_menampilkan_batas_normal_dan_hasil_pemeriksaan_opsional(): void
    {
        $pemesanan = $this->checkIn();

        $this->actingAs($this->petugas->akun)
            ->get(route('petugas.seleksi.show', $pemesanan))
            ->assertOk()
            ->assertSee('Normal: minimal 45 kg')
            ->assertSee('Normal: 90-160 mmHg')
            ->assertSee('Normal: 60-100 mmHg')
            ->assertSee('Normal: 50-100 kali/menit')
            ->assertSee('Normal: 36,5-37,5')
            ->assertSee('Normal: 12,5-17 g/dL')
            ->assertSee('Hasil pemeriksaan kesehatan (opsional)');
    }

    public function test_seleksi_layak_boleh_tanpa_hasil_pemeriksaan_kesehatan(): void
    {
        $pemesanan = $this->checkIn();

        $this->actingAs($this->petugas->akun)
            ->post(route('petugas.seleksi.store', $pemesanan), [
                'berat_badan' => '60', 'tekanan_sistolik' => 120, 'tekanan_diastolik' => 80, 'denyut_nadi' => 72,
                'suhu_tubuh' => '36.7', 'kadar_hb' => '13.5', 'keputusan_seleksi' => 'LAYAK',
                'id_golongan_darah' => GolonganDarah::create(['abo' => 'A', 'rhesus' => 'POSITIF'])->id_golongan_darah,
            ])
            ->assertSessionHasNoErrors();

        $this->assertNull(SeleksiDonor::query()->sole()->hasil_pemeriksaan_kesehatan);
    }

    public function test_form_pengambilan_terisi_waktu_sekarang(): void
    {
        $seleksi = $this->seleksiLayak();

        $this->actingAs($this->petugas->akun)
            ->get(route('petugas.penyumbangan.show', $seleksi))
            ->assertOk()
            ->assertSee('value="2026-09-16T10:30"', false)
            ->assertSee('max="2026-09-16T10:30"', false);
    }

    public function test_waktu_pengambilan_tidak_boleh_masa_depan_atau_sebelum_check_in(): void
    {
        $seleksi = $this->seleksiLayak();
        $kirim = fn (string $waktu) => $this->actingAs($this->petugas->akun)
            ->post(route('petugas.penyumbangan.store', $seleksi), ['waktu_pengambilan' => $waktu, 'volume_ml' => 350, 'hasil_penyumbangan' => 'BERHASIL']);

        $kirim('2026-09-16T10:45')->assertSessionHasErrors(['waktu_pengambilan' => 'Waktu pengambilan tidak boleh di masa depan.']);
        $kirim('2026-09-16T07:59')->assertSessionHasErrors(['waktu_pengambilan' => 'Waktu pengambilan tidak boleh sebelum waktu check-in (16-09-2026 08.00).']);
        $this->assertDatabaseCount('penyumbangan', 0);
        $kirim('2026-09-16T09:00')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('penyumbangan', 1);
    }

    public function test_tandai_semua_tidak_hadir_per_jadwal(): void
    {
        $selesai = $this->jadwal('2026-09-15');
        $belumAda = $this->pemesanan($this->pendonor(), $selesai, 'TERJADWAL');
        $belumAda2 = $this->pemesanan($this->pendonor(), $selesai, 'TERJADWAL');
        $ditinjau = $this->pemesanan($this->pendonor(), $selesai, 'TERJADWAL');
        KuesionerPradonasi::create(['id_pemesanan' => $ditinjau->id_pemesanan, 'waktu_pengisian' => '2026-09-15 07:00:00', 'status_tinjauan' => 'MENUNGGU_TINJAUAN']);
        $hadir = $this->pemesanan($this->pendonor(), $selesai, 'SELESAI');
        $hariIni = $this->pemesanan($this->pendonor(), $this->jadwal('2026-09-16'), 'TERJADWAL');

        $this->actingAs($this->petugas->akun)
            ->get(route('petugas.check-in.index'))
            ->assertSee('Tandai Semua Tidak Hadir (2)');

        $this->actingAs($this->petugas->akun)
            ->patch(route('petugas.jadwal.tidak-hadir', $selesai))
            ->assertRedirect(route('petugas.check-in.index'))
            ->assertSessionHas('success', '2 pendaftaran ditandai Tidak Hadir.');

        $this->assertSame('TIDAK_HADIR', $belumAda->fresh()->status_pemesanan);
        $this->assertSame('TIDAK_HADIR', $belumAda2->fresh()->status_pemesanan);
        $this->assertSame('TERJADWAL', $ditinjau->fresh()->status_pemesanan);
        $this->assertSame('SELESAI', $hadir->fresh()->status_pemesanan);
        $this->assertSame('TERJADWAL', $hariIni->fresh()->status_pemesanan);
    }

    public function test_tandai_semua_ditolak_untuk_jadwal_yang_belum_selesai(): void
    {
        $jadwal = $this->jadwal('2026-09-16');
        $pemesanan = $this->pemesanan($this->pendonor(), $jadwal, 'TERJADWAL');

        $this->actingAs($this->petugas->akun)
            ->patch(route('petugas.jadwal.tidak-hadir', $jadwal))
            ->assertSessionHasErrors(['jadwal' => 'Jadwal ini belum selesai, sehingga pendaftarannya belum dapat ditandai Tidak Hadir.']);

        $this->assertSame('TERJADWAL', $pemesanan->fresh()->status_pemesanan);
    }

    private function checkIn(): PemesananDonor
    {
        $pemesanan = $this->pemesanan($this->pendonor(), $this->jadwal('2026-09-16'), 'CHECK_IN');
        $kuesioner = KuesionerPradonasi::create(['id_pemesanan' => $pemesanan->id_pemesanan, 'waktu_pengisian' => '2026-09-16 07:30:00']);
        $pertanyaan = PertanyaanKuesioner::create(['teks_pertanyaan' => 'Sehat? '.$this->urut, 'jenis_jawaban' => 'YA_TIDAK', 'urutan' => $this->urut, 'status_aktif' => true]);
        JawabanKuesioner::create(['id_kuesioner' => $kuesioner->id_kuesioner, 'id_pertanyaan' => $pertanyaan->id_pertanyaan, 'jawaban' => 'YA']);

        return $pemesanan;
    }

    private function seleksiLayak(): SeleksiDonor
    {
        $pemesanan = $this->checkIn();

        return SeleksiDonor::create([
            'id_pemesanan' => $pemesanan->id_pemesanan, 'id_petugas' => $this->petugas->id_petugas, 'waktu_seleksi' => '2026-09-16 08:30:00',
            'berat_badan' => 60, 'tekanan_sistolik' => 120, 'tekanan_diastolik' => 80, 'denyut_nadi' => 72, 'suhu_tubuh' => 36.6,
            'kadar_hb' => 13.5, 'keputusan_seleksi' => 'LAYAK',
        ]);
    }

    private function jadwal(string $tanggal): JadwalPelayanan
    {
        return JadwalPelayanan::create(['tanggal' => $tanggal, 'jam_mulai' => '08:00', 'jam_selesai' => '12:00', 'kapasitas' => 20, 'status_jadwal' => 'DIBUKA']);
    }

    private function pemesanan(Pendonor $pendonor, JadwalPelayanan $jadwal, string $status): PemesananDonor
    {
        return PemesananDonor::create([
            'id_pendonor' => $pendonor->id_pendonor, 'id_jadwal' => $jadwal->id_jadwal, 'waktu_pemesanan' => '2026-09-01 07:00:00',
            'waktu_checkin' => in_array($status, ['CHECK_IN', 'SELESAI'], true) ? $jadwal->tanggal->toDateString().' 08:00:00' : null,
            'status_pemesanan' => $status,
        ]);
    }

    private function pendonor(): Pendonor
    {
        $akun = $this->akun('PENDONOR');

        return Pendonor::create([
            'id_akun' => $akun->id_akun, 'nik' => str_pad((string) $this->urut, 16, '0', STR_PAD_LEFT), 'nama_lengkap' => 'Pendonor '.$this->urut,
            'jenis_kelamin' => 'LAKI_LAKI', 'tanggal_lahir' => '1990-01-01', 'tempat_lahir' => 'Surabaya', 'alamat' => 'Alamat uji',
            'nomor_telepon' => '0812'.str_pad((string) $this->urut, 8, '0', STR_PAD_LEFT),
        ]);
    }

    private function akun(string $peran): Akun
    {
        $n = ++$this->urut;

        return Akun::create(['email' => "f-{$n}@example.test", 'password_hash' => 'x', 'peran' => $peran, 'status_akun' => 'AKTIF']);
    }
}
