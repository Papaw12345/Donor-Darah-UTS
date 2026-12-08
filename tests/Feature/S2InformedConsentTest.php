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
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// S2: pendonor wajib menyetujui informed consent sebelum kuesioner dikirim (Permenkes 91/2015 Lampiran hlm. 54 g, hlm. 66).
class S2InformedConsentTest extends TestCase
{
    use RefreshDatabase;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-09-15 03:00:00', 'UTC'));
    }

    public function test_kuesioner_tanpa_persetujuan_ditolak(): void
    {
        [$pendonor, $pemesanan, $pertanyaan] = $this->siapIsi();

        $this->actingAs($pendonor->akun)
            ->post(route('pendonor.kuesioner.store', $pemesanan), [
                'answers' => [$pertanyaan->id_pertanyaan => 'TIDAK'],
            ])
            ->assertSessionHasErrors(['persetujuan' => 'Centang persetujuan (informed consent) sebelum mengirim kuesioner.']);

        $this->assertDatabaseCount('kuesioner_pradonasi', 0);
        $this->assertNull($pemesanan->fresh()->kode_checkin);
    }

    public function test_kuesioner_dengan_persetujuan_menyimpan_waktu_persetujuan(): void
    {
        [$pendonor, $pemesanan, $pertanyaan] = $this->siapIsi();

        $this->actingAs($pendonor->akun)
            ->post(route('pendonor.kuesioner.store', $pemesanan), [
                'persetujuan' => '1',
                'answers' => [$pertanyaan->id_pertanyaan => 'TIDAK'],
            ])
            ->assertSessionHasNoErrors();

        $kuesioner = KuesionerPradonasi::query()->sole();
        $this->assertTrue($kuesioner->waktu_persetujuan->equalTo(now()));
    }

    public function test_form_menampilkan_pernyataan_persetujuan(): void
    {
        [$pendonor, $pemesanan] = $this->siapIsi();

        $this->actingAs($pendonor->akun)
            ->get(route('pendonor.kuesioner.show', $pemesanan))
            ->assertOk()
            ->assertSee('Persetujuan Tindakan Medis (Informed Consent)')
            ->assertSee('name="persetujuan"', false);
    }

    public function test_petugas_melihat_waktu_persetujuan(): void
    {
        [$pendonor, $pemesanan, $pertanyaan] = $this->siapIsi();
        $pemesanan->update(['status_pemesanan' => 'CHECK_IN', 'kode_checkin' => 'UDD-00000000000A', 'waktu_checkin' => now()]);
        $kuesioner = KuesionerPradonasi::create([
            'id_pemesanan' => $pemesanan->id_pemesanan,
            'waktu_pengisian' => '2026-09-15 09:00:00',
            'waktu_persetujuan' => '2026-09-15 09:00:00',
        ]);
        JawabanKuesioner::create([
            'id_kuesioner' => $kuesioner->id_kuesioner,
            'id_pertanyaan' => $pertanyaan->id_pertanyaan,
            'jawaban' => 'TIDAK',
        ]);
        $akun = $this->akun('PETUGAS');
        Petugas::create(['id_akun' => $akun->id_akun, 'nomor_petugas' => 'S2-1', 'nama_petugas' => 'Petugas S2']);

        $this->actingAs($akun)
            ->get(route('petugas.kuesioner.show', $pemesanan))
            ->assertOk()
            ->assertSee('Informed consent')
            ->assertSee('15-09-2026 09.00');
    }

    private function siapIsi(): array
    {
        $akun = $this->akun('PENDONOR');
        $pendonor = Pendonor::create([
            'id_akun' => $akun->id_akun,
            'nik' => str_pad((string) $this->urut, 16, '0', STR_PAD_LEFT),
            'nama_lengkap' => 'Pendonor S2',
            'jenis_kelamin' => 'PEREMPUAN',
            'tanggal_lahir' => '1998-01-01',
            'tempat_lahir' => 'Surabaya',
            'alamat' => 'Alamat uji',
            'nomor_telepon' => '081300000001',
        ]);
        $jadwal = JadwalPelayanan::create([
            'tanggal' => '2026-09-15',
            'jam_mulai' => '08:00',
            'jam_selesai' => '14:00',
            'kapasitas' => 5,
            'status_jadwal' => 'DIBUKA',
        ]);
        $pemesanan = PemesananDonor::create([
            'id_pendonor' => $pendonor->id_pendonor,
            'id_jadwal' => $jadwal->id_jadwal,
            'waktu_pemesanan' => now(),
            'status_pemesanan' => 'TERJADWAL',
        ]);
        $pertanyaan = PertanyaanKuesioner::create([
            'teks_pertanyaan' => 'Apakah Anda sedang demam?',
            'jenis_jawaban' => 'YA_TIDAK',
            'urutan' => 1,
            'status_aktif' => true,
            'konfigurasi_pemicu' => 'JIKA_YA',
        ]);

        return [$pendonor, $pemesanan, $pertanyaan];
    }

    private function akun(string $peran): Akun
    {
        $n = ++$this->urut;

        return Akun::create([
            'email' => "s2-{$n}@example.test",
            'password_hash' => 'test-password-hash',
            'peran' => $peran,
            'status_akun' => 'AKTIF',
        ]);
    }
}
