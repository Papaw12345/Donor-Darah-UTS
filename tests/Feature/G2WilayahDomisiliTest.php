<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\JadwalPelayanan;
use App\Models\PemesananDonor;
use App\Models\Pendonor;
use Carbon\CarbonImmutable;
use Database\Seeders\WilayahKhususTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Gerbang 2: alamat administratif terstruktur + snapshot domisili saat pemesanan.
 * Master wilayah memakai seeder KHUSUS_TEST (kode berawalan 'T9', BUKAN kode Kemendagri).
 */
class G2WilayahDomisiliTest extends TestCase
{
    use RefreshDatabase;

    private const KEL_A = 'T9.01.01.0001';   // Kecamatan Uji A
    private const KEL_A2 = 'T9.01.01.0002';
    private const KEL_B = 'T9.01.02.0001';   // Kecamatan Uji B
    private const KEL_LUAR = 'T8.01.01.0001'; // provinsi uji lain (pendonor luar wilayah UDD)

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-09-15 03:00:00', 'UTC'));
        $this->seed(WilayahKhususTestSeeder::class);
        // Kelas ini menguji mode WAJIB (setelah master resmi dimuat); mode transisi ada di G2WilayahTransisiMasterTest.
        config(['udd.domisili_wajib' => true]);
    }

    // ---------- registrasi ----------

    public function test_registration_stores_valid_kelurahan_code(): void
    {
        $this->post(route('register.store'), $this->registrationPayload(self::KEL_A))
            ->assertSessionHasNoErrors();

        $this->assertSame(self::KEL_A, Pendonor::where('nik', '9999000000000001')->value('kode_kelurahan'));
    }

    public function test_registration_accepts_donor_outside_udd_area(): void
    {
        $this->post(route('register.store'), $this->registrationPayload(self::KEL_LUAR))
            ->assertSessionHasNoErrors();

        $this->assertSame(self::KEL_LUAR, Pendonor::where('nik', '9999000000000001')->value('kode_kelurahan'));
    }

    public function test_registration_requires_kelurahan(): void
    {
        $payload = $this->registrationPayload(self::KEL_A);
        unset($payload['kode_kelurahan']);

        $this->post(route('register.store'), $payload)->assertSessionHasErrors('kode_kelurahan');
        $this->assertSame(0, Pendonor::count());
    }

    public function test_registration_rejects_code_that_is_not_a_kelurahan(): void
    {
        $payload = $this->registrationPayload(self::KEL_A);
        $payload['kode_kelurahan'] = 'T9.01.01'; // kode KECAMATAN

        $this->post(route('register.store'), $payload)->assertSessionHasErrors('kode_kelurahan');
        $this->assertSame(0, Pendonor::count());
    }

    public function test_registration_rejects_unknown_code(): void
    {
        $this->post(route('register.store'), $this->registrationPayload('T9.01.01.9999'))
            ->assertSessionHasErrors('kode_kelurahan');
        $this->assertSame(0, Pendonor::count());
    }

    public function test_registration_rejects_inconsistent_parent_chain(): void
    {
        $payload = $this->registrationPayload(self::KEL_A);
        $payload['kode_kecamatan'] = 'T9.01.02'; // kecamatan lain

        $this->post(route('register.store'), $payload)->assertSessionHasErrors('kode_kelurahan');
        $this->assertSame(0, Pendonor::count());
    }

    public function test_registration_form_shows_province_options(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('name="kode_provinsi"', false)
            ->assertSee('name="kode_kelurahan"', false)
            ->assertSee('Provinsi Uji Satu');
    }

    public function test_registration_form_without_temporary_optional_hint(): void
    {
        config(['udd.domisili_wajib' => false]); // mode opsional: dulu menampilkan catatan sementara
        $this->get(route('register'))->assertOk()
            ->assertSee('name="kode_kelurahan"', false)
            ->assertDontSee('Opsional untuk sementara');
    }

    public function test_registration_sections_are_ordered_without_continuation_heading(): void
    {
        // Alamat, lalu domisili administratif, lalu kontak; tidak ada judul "(lanjutan)" yang memecah satu bagian.
        $this->get(route('register'))
            ->assertOk()
            ->assertSeeInOrder(['<legend>Alamat</legend>', '<legend>Domisili administratif</legend>', '<legend>Kontak dan pekerjaan</legend>'], false)
            ->assertDontSee('(lanjutan)');
    }

    public function test_cascade_script_discards_stale_child_responses(): void
    {
        // Regresi G2V4-04: perilaku diuji di browser (bukti _g2_evidence/G2v5_race_ajax_dropdown.txt); test ini menjaga penjaga race tetap ada.
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('new AbortController()', false)
            ->assertSee('if (sel.value !== induk || pengendali[level + 1] !== ctrl) { return; }', false);
    }

    // ---------- endpoint anak wilayah ----------

    public function test_children_endpoint_returns_only_direct_children(): void
    {
        $this->getJson(route('wilayah.anak', ['induk' => 'T9.01']))
            ->assertOk()
            ->assertExactJson([
                ['kode' => 'T9.01.01', 'nama' => 'Kecamatan Uji A'],
                ['kode' => 'T9.01.02', 'nama' => 'Kecamatan Uji B'],
            ]);
    }

    public function test_children_endpoint_returns_provinces_without_parent(): void
    {
        $this->getJson(route('wilayah.anak'))
            ->assertOk()
            ->assertJsonFragment(['kode' => 'T9', 'nama' => 'Provinsi Uji Satu'])
            ->assertJsonFragment(['kode' => 'T8', 'nama' => 'Provinsi Uji Dua']);
    }

    // ---------- profil ----------

    public function test_profile_update_changes_kelurahan(): void
    {
        $pendonor = $this->createPendonor(self::KEL_A);

        $this->actingAs($pendonor->akun)
            ->put(route('pendonor.profil.update'), $this->profilePayload($pendonor, self::KEL_B))
            ->assertSessionHasNoErrors();

        $this->assertSame(self::KEL_B, $pendonor->fresh()->kode_kelurahan);
    }

    public function test_profile_update_rejects_invalid_kelurahan_without_changing_data(): void
    {
        $pendonor = $this->createPendonor(self::KEL_A);

        $this->actingAs($pendonor->akun)
            ->put(route('pendonor.profil.update'), $this->profilePayload($pendonor, 'T9.01'))
            ->assertSessionHasErrors('kode_kelurahan');

        $this->assertSame(self::KEL_A, $pendonor->fresh()->kode_kelurahan);
    }

    public function test_profile_page_shows_existing_selection_and_legacy_notice(): void
    {
        $withCode = $this->createPendonor(self::KEL_A2);
        $this->actingAs($withCode->akun)->get(route('pendonor.profil.show'))
            ->assertOk()
            ->assertSee('Kelurahan Uji A2')
            ->assertSee('value="'.self::KEL_A2.'" selected', false);

        $legacy = $this->createPendonor(null);
        $this->actingAs($legacy->akun)->get(route('pendonor.profil.show'))
            ->assertOk()
            ->assertSee('Domisili administratif belum terpetakan');
    }

    // ---------- snapshot domisili saat pemesanan ----------

    public function test_booking_snapshots_domicile_and_survives_profile_change(): void
    {
        $pendonor = $this->createPendonor(self::KEL_A);
        $jadwal1 = $this->createSchedule('2026-10-15');
        $jadwal2 = $this->createSchedule('2026-12-20');

        $this->actingAs($pendonor->akun)->post(route('pendonor.pemesanan.store', $jadwal1))->assertSessionHasNoErrors();
        $this->actingAs($pendonor->akun)->put(route('pendonor.profil.update'), $this->profilePayload($pendonor, self::KEL_B))->assertSessionHasNoErrors();
        $this->actingAs($pendonor->akun)->post(route('pendonor.pemesanan.store', $jadwal2))->assertSessionHasNoErrors();

        $p1 = PemesananDonor::where('id_jadwal', $jadwal1->id_jadwal)->firstOrFail();
        $p2 = PemesananDonor::where('id_jadwal', $jadwal2->id_jadwal)->firstOrFail();
        $this->assertSame(self::KEL_A, $p1->kode_kelurahan_saat_pesan);
        $this->assertSame(self::KEL_B, $p2->kode_kelurahan_saat_pesan);
    }

    public function test_legacy_donor_without_kelurahan_can_still_book_and_snapshot_stays_null(): void
    {
        $pendonor = $this->createPendonor(null);
        $jadwal = $this->createSchedule('2026-10-15');

        $this->actingAs($pendonor->akun)->post(route('pendonor.pemesanan.store', $jadwal))->assertSessionHasNoErrors();

        $p = PemesananDonor::where('id_jadwal', $jadwal->id_jadwal)->firstOrFail();
        $this->assertSame('TERJADWAL', $p->status_pemesanan);
        $this->assertNull($p->kode_kelurahan_saat_pesan);
    }

    public function test_existing_booking_rows_are_not_backfilled(): void
    {
        $pendonor = $this->createPendonor(self::KEL_A);
        $lama = PemesananDonor::create([
            'id_pendonor' => $pendonor->id_pendonor, 'id_jadwal' => $this->createSchedule('2026-10-15')->id_jadwal,
            'waktu_pemesanan' => now(), 'status_pemesanan' => 'TERJADWAL',
        ]);

        $this->assertNull($lama->fresh()->kode_kelurahan_saat_pesan);
    }

    // ---------- integritas skema ----------

    public function test_foreign_keys_reject_unknown_codes(): void
    {
        $pendonor = $this->createPendonor(self::KEL_A);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('pendonor')->where('id_pendonor', $pendonor->id_pendonor)->update(['kode_kelurahan' => 'XX.99.99.9999']);
    }

    // ---------- helper ----------

    private function registrationPayload(string $kel): array
    {
        $parts = explode('.', $kel);

        return [
            'email' => 'sintetis1@contoh.test', 'password' => 'rahasia-uji-123', 'password_confirmation' => 'rahasia-uji-123',
            'nik' => '9999000000000001', 'nama_lengkap' => 'DATA SINTETIS Satu', 'jenis_kelamin' => 'PEREMPUAN',
            'tanggal_lahir' => '1998-04-04', 'tempat_lahir' => 'Kota Uji', 'alamat' => 'Jl. Uji No. 1 RT 01/RW 02',
            'nomor_telepon' => '081200000001', 'pekerjaan' => null, 'alamat_kantor' => null,
            'kode_provinsi' => $parts[0], 'kode_kabupaten_kota' => $parts[0].'.'.$parts[1],
            'kode_kecamatan' => $parts[0].'.'.$parts[1].'.'.$parts[2], 'kode_kelurahan' => $kel,
        ];
    }

    private function profilePayload(Pendonor $p, string $kel): array
    {
        $parts = explode('.', $kel);

        return [
            'nama_lengkap' => $p->nama_lengkap, 'tempat_lahir' => $p->tempat_lahir, 'alamat' => $p->alamat,
            'nomor_telepon' => $p->nomor_telepon, 'pekerjaan' => $p->pekerjaan, 'alamat_kantor' => $p->alamat_kantor,
            'kode_provinsi' => $parts[0], 'kode_kabupaten_kota' => ($parts[1] ?? null) ? $parts[0].'.'.$parts[1] : null,
            'kode_kecamatan' => ($parts[2] ?? null) ? $parts[0].'.'.$parts[1].'.'.$parts[2] : null, 'kode_kelurahan' => $kel,
        ];
    }

    private function createPendonor(?string $kel): Pendonor
    {
        $this->seq++;
        $akun = Akun::create([
            'email' => "sintetis{$this->seq}@contoh.test", 'password_hash' => Hash::make('rahasia-uji-123'),
            'peran' => 'PENDONOR', 'status_akun' => 'AKTIF',
        ]);
        $p = Pendonor::create([
            'id_akun' => $akun->id_akun, 'nik' => '99990000000001'.str_pad((string) $this->seq, 2, '0', STR_PAD_LEFT),
            'nama_lengkap' => "DATA SINTETIS {$this->seq}", 'jenis_kelamin' => 'LAKI_LAKI', 'tanggal_lahir' => '1995-01-01',
            'tempat_lahir' => 'Kota Uji', 'alamat' => 'Jl. Uji', 'nomor_telepon' => '0812'.str_pad((string) $this->seq, 8, '0', STR_PAD_LEFT),
        ]);
        if ($kel !== null) {
            DB::table('pendonor')->where('id_pendonor', $p->id_pendonor)->update(['kode_kelurahan' => $kel]);
        }

        return $p->fresh();
    }

    private function createSchedule(string $tanggal): JadwalPelayanan
    {
        return JadwalPelayanan::create(['tanggal' => $tanggal, 'jam_mulai' => '08:00', 'jam_selesai' => '10:00', 'kapasitas' => 5, 'status_jadwal' => 'DIBUKA']);
    }
}
