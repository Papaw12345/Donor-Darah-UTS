<?php

namespace Tests\Feature;

use Database\Seeders\WilayahKhususTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Guard seeder data KHUSUS TEST: hanya boleh berjalan pada database yang SECARA EKSPLISIT diizinkan
 * (config udd.db_test_diizinkan / env UDD_DB_TEST_DIIZINKAN) dan tidak pernah di production.
 * APP_ENV=local/testing saja tidak cukup.
 */
class G2WilayahSeederGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_runs_on_explicitly_allowed_test_database(): void
    {
        config(['udd.db_test_diizinkan' => [DB::connection()->getDatabaseName()]]);

        $this->seed(WilayahKhususTestSeeder::class);

        $this->assertSame(15, DB::table('wilayah_administrasi')->where('sumber_data', 'KHUSUS_TEST')->count());
    }

    public function test_seeder_refuses_database_not_in_allowlist(): void
    {
        config(['udd.db_test_diizinkan' => ['udd_g2_test_lain']]);

        $this->assertSeederDitolak('tidak diizinkan');
    }

    public function test_seeder_refuses_when_allowlist_is_empty_even_in_local_environment(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        config(['udd.db_test_diizinkan' => []]);

        $this->assertSeederDitolak('tidak diizinkan');
    }

    public function test_seeder_refuses_production_even_when_database_is_allowlisted(): void
    {
        config(['udd.db_test_diizinkan' => [DB::connection()->getDatabaseName()]]);
        $this->app->detectEnvironment(fn () => 'production');

        $this->assertSeederDitolak('production');
    }

    private function assertSeederDitolak(string $pesan): void
    {
        try {
            (new WilayahKhususTestSeeder)->run();
            $this->fail('Seeder seharusnya ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($pesan, $e->getMessage());
        }
        $this->assertSame(0, DB::table('wilayah_administrasi')->count());
    }
}
