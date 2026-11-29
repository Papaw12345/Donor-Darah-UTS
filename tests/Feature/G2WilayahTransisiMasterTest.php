<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\Pendonor;
use Carbon\CarbonImmutable;
use Database\Seeders\WilayahKhususTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Gerbang 2 — mode transisi: sebelum master wilayah resmi dimuat, registrasi & profil TIDAK boleh terkunci
 * dan tidak boleh mengisi kode palsu. Domisili administratif wajib hanya bila config udd.domisili_wajib = true
 * DAN master kelurahan/desa sudah berisi data.
 */
class G2WilayahTransisiMasterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-09-15 03:00:00', 'UTC'));
    }

    public function test_registration_works_without_domicile_when_master_is_empty(): void
    {
        $this->post(route('register.store'), $this->payload())->assertSessionHasNoErrors();

        $this->assertSame(1, Pendonor::count());
        $this->assertNull(Pendonor::first()->kode_kelurahan);
    }

    public function test_registration_is_not_locked_when_flag_on_but_master_empty(): void
    {
        config(['udd.domisili_wajib' => true]);

        $this->post(route('register.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(1, Pendonor::count());
    }

    public function test_register_form_explains_missing_master_and_has_no_required_domicile_select(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Master wilayah administratif belum tersedia')
            ->assertDontSee('name="kode_kelurahan"', false);
    }

    public function test_optional_mode_still_validates_domicile_when_provided(): void
    {
        $this->seed(WilayahKhususTestSeeder::class);

        $this->post(route('register.store'), $this->payload([
            'kode_provinsi' => 'T9', 'kode_kabupaten_kota' => 'T9.01', 'kode_kecamatan' => 'T9.01.02', 'kode_kelurahan' => 'T9.01.01.0001',
        ]))->assertSessionHasErrors('kode_kelurahan');
        $this->assertSame(0, Pendonor::count());
    }

    public function test_optional_mode_rejects_partial_domicile(): void
    {
        $this->seed(WilayahKhususTestSeeder::class);

        $this->post(route('register.store'), $this->payload(['kode_provinsi' => 'T9']))
            ->assertSessionHasErrors('kode_kelurahan');
        $this->assertSame(0, Pendonor::count());
    }

    public function test_optional_mode_with_master_shows_selects_without_required_attribute(): void
    {
        $this->seed(WilayahKhususTestSeeder::class);

        $html = $this->get(route('register'))->assertOk()->assertSee('name="kode_kelurahan"', false)->getContent();
        $this->assertDoesNotMatchRegularExpression('/<select[^>]*name="kode_kelurahan"[^>]*required/', $html);
    }

    public function test_mandatory_mode_requires_domicile_when_master_loaded(): void
    {
        config(['udd.domisili_wajib' => true]);
        $this->seed(WilayahKhususTestSeeder::class);

        $this->post(route('register.store'), $this->payload())->assertSessionHasErrors('kode_kelurahan');
        $this->assertSame(0, Pendonor::count());
    }

    public function test_profile_update_without_domicile_keeps_existing_code_in_optional_mode(): void
    {
        $this->seed(WilayahKhususTestSeeder::class);
        $akun = Akun::create(['email' => 'transisi@contoh.test', 'password_hash' => Hash::make('rahasia-uji-123'), 'peran' => 'PENDONOR', 'status_akun' => 'AKTIF']);
        $p = Pendonor::create(['id_akun' => $akun->id_akun, 'nik' => '9999000000000901', 'nama_lengkap' => 'DATA SINTETIS Transisi',
            'jenis_kelamin' => 'LAKI_LAKI', 'tanggal_lahir' => '1995-01-01', 'tempat_lahir' => 'Kota Uji', 'alamat' => 'Jl. Uji', 'nomor_telepon' => '081200000901']);
        DB::table('pendonor')->where('id_pendonor', $p->id_pendonor)->update(['kode_kelurahan' => 'T9.01.01.0001']);

        $this->actingAs($akun)->put(route('pendonor.profil.update'), [
            'nama_lengkap' => 'Nama Baru', 'tempat_lahir' => 'Kota Uji', 'alamat' => 'Jl. Uji', 'nomor_telepon' => '081200000901',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Nama Baru', $p->fresh()->nama_lengkap);
        $this->assertSame('T9.01.01.0001', $p->fresh()->kode_kelurahan);
    }

    private function payload(array $extra = []): array
    {
        return [
            'email' => 'transisi1@contoh.test', 'password' => 'rahasia-uji-123', 'password_confirmation' => 'rahasia-uji-123',
            'nik' => '9999000000000801', 'nama_lengkap' => 'DATA SINTETIS Transisi', 'jenis_kelamin' => 'PEREMPUAN',
            'tanggal_lahir' => '1998-04-04', 'tempat_lahir' => 'Kota Uji', 'alamat' => 'Jl. Uji No. 1',
            'nomor_telepon' => '081200000801',
        ] + $extra;
    }
}
