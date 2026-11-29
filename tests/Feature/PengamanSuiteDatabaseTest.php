<?php

namespace Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use RuntimeException;
use Tests\TestCase;

/**
 * Pengaman suite harus aktif SEBELUM RefreshDatabase: aplikasi yang dibangun dari .env seperti .env operasional
 * (MySQL port 3306) ditolak saat bootstrap, sebelum ada koneksi atau reset database.
 * Simulasi memakai file .env tiruan karena Dotenv (immutable) menimpa kembali variabel yang dulu dimuatnya sendiri,
 * sehingga mengubah $_ENV/putenv saja tidak mewakili kondisi nyata.
 */
class PengamanSuiteDatabaseTest extends TestCase
{
    private ?string $envSementara = null;

    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        if ($this->envSementara !== null) {
            $app->useEnvironmentPath($this->envSementara);
        }
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_bootstrap_dari_env_operasional_port_3306_ditolak_sebelum_koneksi(): void
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'uji_pengaman_env_'.getmypid();
        @mkdir($dir);
        file_put_contents($dir.DIRECTORY_SEPARATOR.'.env', "DB_CONNECTION=mysql\nDB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=udd_g2_phpunit\n");
        // DB_CONNECTION/DB_DATABASE ditetapkan phpunit.xml (eksternal), jadi ditimpa sementara agar sama dengan suite MySQL
        $kunci = ['DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'udd_g2_phpunit'];
        $lama = [];
        foreach ($kunci as $k => $v) {
            $lama[$k] = [$_ENV[$k] ?? null, $_SERVER[$k] ?? null, getenv($k)];
            $_ENV[$k] = $v; $_SERVER[$k] = $v; putenv("{$k}={$v}");
        }
        $ditolak = null;
        try {
            $this->envSementara = $dir;
            try {
                $this->refreshApplication();
            } catch (RuntimeException $e) {
                $ditolak = $e->getMessage();
            }
        } finally {
            foreach ($lama as $k => [$env, $server, $put]) {
                if ($env === null) { unset($_ENV[$k]); } else { $_ENV[$k] = $env; }
                if ($server === null) { unset($_SERVER[$k]); } else { $_SERVER[$k] = $server; }
                putenv($put === false ? $k : "{$k}={$put}");
            }
            $this->envSementara = null;
            @unlink($dir.DIRECTORY_SEPARATOR.'.env'); @rmdir($dir);
            $this->refreshApplication();
        }
        $this->assertNotNull($ditolak, 'aplikasi dari .env port 3306 seharusnya ditolak saat bootstrap');
        $this->assertStringStartsWith("Suite test MySQL menolak port '3306'", $ditolak);
    }
}
