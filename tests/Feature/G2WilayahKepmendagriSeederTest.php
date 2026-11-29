<?php

namespace Tests\Feature;

use Database\Seeders\WilayahKepmendagriSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** Importer master wilayah resmi (Kepmendagri 300.2.2-2138/2025) dari CSV kandidat yang tervalidasi. */
class G2WilayahKepmendagriSeederTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = __DIR__.'/../Fixtures/wilayah_kepmendagri_contoh.csv';

    protected function setUp(): void
    {
        parent::setUp();
        config(['udd.wilayah_csv' => self::FIXTURE, 'udd.wilayah_csv_sha256' => hash_file('sha256', self::FIXTURE),
            'udd.wilayah_target' => WilayahKepmendagriSeeder::identitasKoneksi()]);
    }

    // ---------- default-deny: target koneksi harus dinyatakan eksplisit dan cocok ----------

    public function test_refuses_in_local_environment_when_target_is_not_declared(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        config(['udd.wilayah_target' => null]);

        $this->assertDitolak('target');
    }

    public function test_refuses_when_declared_target_is_a_different_database(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        config(['udd.wilayah_target' => 'mysql@3306/donor_darah_udd']);

        $this->assertDitolak('target');
    }

    public function test_refuses_production_even_with_permission_flag_when_target_mismatches(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['udd.wilayah_izin_produksi' => true, 'udd.wilayah_target' => 'mysql@3306/lain']);

        $this->assertDitolak('target');
    }

    public function test_identity_is_read_from_the_live_connection(): void
    {
        $db = DB::connection()->getDatabaseName();
        if (DB::getDriverName() === 'mysql') {
            // Port dibaca dari server (@@port), bukan dari .env; nama DB = koneksi aktif.
            $this->assertSame('mysql@'.DB::selectOne('SELECT @@port AS p')->p.'/'.$db, WilayahKepmendagriSeeder::identitasKoneksi());
            $this->assertMatchesRegularExpression('/^mysql@\d+\/'.preg_quote($db, '/').'$/', WilayahKepmendagriSeeder::identitasKoneksi());
        } else {
            $this->assertSame('sqlite/:memory:', WilayahKepmendagriSeeder::identitasKoneksi());
        }
    }

    public function test_imports_all_levels_with_parents_and_names(): void
    {
        $this->seed(WilayahKepmendagriSeeder::class);

        $this->assertSame(10, DB::table('wilayah_administrasi')->count());
        // Urutan ENUM berbeda antar-engine (MySQL: indeks), jadi diurutkan di PHP.
        $perTingkat = DB::table('wilayah_administrasi')->selectRaw('tingkat, COUNT(*) n')->groupBy('tingkat')->pluck('n', 'tingkat')->map(fn ($n) => (int) $n)->all();
        ksort($perTingkat);
        $this->assertSame(['KABUPATEN_KOTA' => 2, 'KECAMATAN' => 2, 'KELURAHAN_DESA' => 4, 'PROVINSI' => 2], $perTingkat);
        $this->assertSame('2 x 11 Anam Lingkuang', DB::table('wilayah_administrasi')->where('kode', '13.05.04')->value('nama'));
        $this->assertSame('13.05.04', DB::table('wilayah_administrasi')->where('kode', '13.05.04.2002')->value('kode_induk'));
    }

    public function test_rerun_is_idempotent(): void
    {
        $this->seed(WilayahKepmendagriSeeder::class);
        $this->seed(WilayahKepmendagriSeeder::class);

        $this->assertSame(10, DB::table('wilayah_administrasi')->count());
    }

    public function test_rejects_csv_whose_checksum_does_not_match(): void
    {
        config(['udd.wilayah_csv_sha256' => str_repeat('0', 64)]);

        $this->assertDitolak('SHA-256');
    }

    public function test_rejects_csv_with_missing_parent_without_partial_import(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'wil');
        file_put_contents($file, "kode,nama,tingkat,kode_induk,sumber_data\n11,Aceh,PROVINSI,,KEPMENDAGRI_300.2.2-2138_2025\n11.99.01,Kec Yatim,KECAMATAN,11.99,KEPMENDAGRI_300.2.2-2138_2025\n");
        config(['udd.wilayah_csv' => $file, 'udd.wilayah_csv_sha256' => hash_file('sha256', $file)]);

        $this->assertDitolak('induk');
        unlink($file);
    }

    public function test_refuses_production_without_explicit_permission(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['udd.wilayah_izin_produksi' => false]);

        $this->assertDitolak('production');
    }

    private function assertDitolak(string $pesan): void
    {
        try {
            (new WilayahKepmendagriSeeder)->run();
            $this->fail('Importer seharusnya menolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($pesan, $e->getMessage());
        }
        $this->assertSame(0, DB::table('wilayah_administrasi')->count());
    }
}
