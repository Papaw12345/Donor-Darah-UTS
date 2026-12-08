<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\GolonganDarah;
use App\Models\JadwalPelayanan;
use App\Models\JenisKomponenDarah;
use App\Models\PemesananDonor;
use App\Models\Pendonor;
use App\Models\Penyumbangan;
use App\Models\Petugas;
use App\Models\SeleksiDonor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// V1: masa simpan per komponen (Permenkes 91/2015 Lampiran: TC 5 hari hlm. 113, FFP maks. 2 tahun hlm. 120;
// WB/PRC "sesuai validasi, tergantung antikoagulan" hlm. 105, 109 -> CPDA-1 35 hari, SAGM 42 hari).
// V2: satu kantong menghasilkan WB saja, atau komponen (PRC/TC/FFP) masing-masing paling banyak satu unit.
class V1V2UnitKomponenAturanTest extends TestCase
{
    use RefreshDatabase;

    private int $urut = 0;

    private Petugas $petugas;

    private array $komponen = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-09-20 03:00:00', 'UTC'));
        foreach ([['WB', 'Whole Blood'], ['PRC', 'Packed Red Cell'], ['TC', 'Thrombocyte Concentrate'], ['FFP', 'Fresh Frozen Plasma']] as [$kode, $nama]) {
            $this->komponen[$kode] = JenisKomponenDarah::create(['kode_komponen' => $kode, 'nama_komponen' => $nama]);
        }
        $this->petugas = $this->petugasBaru();
    }

    public function test_tc_lebih_dari_5_hari_ditolak_dan_tepat_5_hari_diterima(): void
    {
        $kantong = $this->kantong();

        $this->simpan($kantong, 'TC', '2026-09-15', '2026-09-21')
            ->assertSessionHasErrors(['tanggal_kedaluwarsa' => 'Masa simpan TC paling lama 5 hari dari tanggal pembuatan.']);
        $this->simpan($kantong, 'TC', '2026-09-15', '2026-09-20')->assertSessionHasNoErrors();
    }

    public function test_batas_masa_simpan_wb_prc_ffp(): void
    {
        $this->simpan($this->kantong(), 'WB', '2026-09-15', '2026-10-21')->assertSessionHasErrors('tanggal_kedaluwarsa');
        $this->simpan($this->kantong(), 'WB', '2026-09-15', '2026-10-20')->assertSessionHasNoErrors();
        $this->simpan($this->kantong(), 'PRC', '2026-09-15', '2026-10-28')->assertSessionHasErrors('tanggal_kedaluwarsa');
        $this->simpan($this->kantong(), 'PRC', '2026-09-15', '2026-10-27')->assertSessionHasNoErrors();
        $this->simpan($this->kantong(), 'FFP', '2026-09-15', '2028-09-15')->assertSessionHasErrors('tanggal_kedaluwarsa');
        $this->simpan($this->kantong(), 'FFP', '2026-09-15', '2028-09-14')->assertSessionHasNoErrors();
    }

    public function test_tanggal_pembuatan_tidak_boleh_sebelum_pengambilan_atau_setelah_hari_ini(): void
    {
        $kantong = $this->kantong();

        $this->simpan($kantong, 'PRC', '2026-09-14', '2026-10-01')
            ->assertSessionHasErrors(['tanggal_pembuatan' => 'Tanggal pembuatan tidak boleh sebelum tanggal pengambilan darah (15-09-2026).']);
        $this->simpan($kantong, 'PRC', '2026-09-21', '2026-10-01')
            ->assertSessionHasErrors(['tanggal_pembuatan' => 'Tanggal pembuatan tidak boleh setelah hari ini.']);
        $this->assertDatabaseCount('unit_komponen_darah', 0);
    }

    public function test_wb_tidak_boleh_bersama_komponen_lain(): void
    {
        $kantongWb = $this->kantong();
        $this->simpan($kantongWb, 'WB', '2026-09-15', '2026-10-01')->assertSessionHasNoErrors();
        $this->simpan($kantongWb, 'PRC', '2026-09-15', '2026-10-01')
            ->assertSessionHasErrors(['id_jenis_komponen' => 'Kantong ini sudah dicatat sebagai WB, sehingga tidak dapat diolah menjadi komponen lain.']);

        $kantongKomponen = $this->kantong();
        $this->simpan($kantongKomponen, 'PRC', '2026-09-15', '2026-10-01')->assertSessionHasNoErrors();
        $this->simpan($kantongKomponen, 'WB', '2026-09-15', '2026-10-01')
            ->assertSessionHasErrors(['id_jenis_komponen' => 'WB tidak dapat dicatat karena kantong ini sudah diolah menjadi komponen.']);
    }

    public function test_satu_jenis_komponen_hanya_satu_unit_per_kantong(): void
    {
        $kantong = $this->kantong();
        $this->simpan($kantong, 'PRC', '2026-09-15', '2026-10-01')->assertSessionHasNoErrors();
        $this->simpan($kantong, 'TC', '2026-09-15', '2026-09-20')->assertSessionHasNoErrors();
        $this->simpan($kantong, 'FFP', '2026-09-15', '2027-09-15')->assertSessionHasNoErrors();
        $this->simpan($kantong, 'PRC', '2026-09-15', '2026-10-01')
            ->assertSessionHasErrors(['id_jenis_komponen' => 'PRC dari kantong ini sudah dicatat.']);

        $this->assertDatabaseCount('unit_komponen_darah', 3);
    }

    public function test_form_mengisi_otomatis_tanggal_dan_batas_masa_simpan(): void
    {
        $kantong = $this->kantong();

        $this->actingAs($this->petugas->akun)
            ->get(route('petugas.unit-komponen.show', $kantong))
            ->assertOk()
            ->assertSee('value="2026-09-15"', false)
            ->assertSee('data-masa-simpan-maks="5"', false)
            ->assertSee('data-masa-simpan-awal="365"', false);
    }

    private function simpan(Penyumbangan $kantong, string $kode, string $pembuatan, string $kedaluwarsa)
    {
        return $this->actingAs($this->petugas->akun)->post(route('petugas.unit-komponen.store', $kantong), [
            'id_jenis_komponen' => $this->komponen[$kode]->id_jenis_komponen,
            'tanggal_pembuatan' => $pembuatan,
            'tanggal_kedaluwarsa' => $kedaluwarsa,
        ]);
    }

    private function kantong(): Penyumbangan
    {
        $akun = $this->akun('PENDONOR');
        $golongan = GolonganDarah::firstOrCreate(['abo' => 'O', 'rhesus' => 'POSITIF']);
        $pendonor = Pendonor::create([
            'id_akun' => $akun->id_akun,
            'id_golongan_darah' => $golongan->id_golongan_darah,
            'nik' => str_pad((string) $this->urut, 16, '0', STR_PAD_LEFT),
            'nama_lengkap' => 'Pendonor '.$this->urut,
            'jenis_kelamin' => 'LAKI_LAKI',
            'tanggal_lahir' => '1990-01-01',
            'tempat_lahir' => 'Surabaya',
            'alamat' => 'Alamat uji',
            'nomor_telepon' => '0812'.str_pad((string) $this->urut, 8, '0', STR_PAD_LEFT),
        ]);
        $jadwal = JadwalPelayanan::create(['tanggal' => '2026-09-15', 'jam_mulai' => '08:00', 'jam_selesai' => '12:00', 'kapasitas' => 50, 'status_jadwal' => 'DIBUKA']);
        $pemesanan = PemesananDonor::create([
            'id_pendonor' => $pendonor->id_pendonor, 'id_jadwal' => $jadwal->id_jadwal,
            'waktu_pemesanan' => '2026-09-14 07:00:00', 'waktu_checkin' => '2026-09-15 08:00:00', 'status_pemesanan' => 'SELESAI',
        ]);
        $seleksi = SeleksiDonor::create([
            'id_pemesanan' => $pemesanan->id_pemesanan, 'id_petugas' => $this->petugas->id_petugas, 'waktu_seleksi' => '2026-09-15 08:30:00',
            'berat_badan' => 60, 'tekanan_sistolik' => 120, 'tekanan_diastolik' => 80, 'denyut_nadi' => 72, 'suhu_tubuh' => 36.6, 'kadar_hb' => 13.5,
            'keputusan_seleksi' => 'LAYAK',
        ]);

        return Penyumbangan::create([
            'id_seleksi' => $seleksi->id_seleksi, 'id_petugas_pencatat' => $this->petugas->id_petugas,
            'waktu_pengambilan' => '2026-09-15 09:00:00', 'volume_ml' => 350, 'hasil_penyumbangan' => 'BERHASIL',
        ]);
    }

    private function petugasBaru(): Petugas
    {
        $akun = $this->akun('PETUGAS');

        return Petugas::create(['id_akun' => $akun->id_akun, 'nomor_petugas' => 'V-'.$this->urut, 'nama_petugas' => 'Petugas V']);
    }

    private function akun(string $peran): Akun
    {
        $n = ++$this->urut;

        return Akun::create(['email' => "v12-{$n}@example.test", 'password_hash' => 'x', 'peran' => $peran, 'status_akun' => 'AKTIF']);
    }
}
