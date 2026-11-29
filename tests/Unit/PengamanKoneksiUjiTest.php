<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\PengamanKoneksiUji;

/**
 * Pengaman suite test: koneksi yang boleh di-reset oleh RefreshDatabase hanya SQLite :memory: atau MySQL TEST
 * (host lokal, port yang diizinkan, nama database uji yang diizinkan). Nama database saja tidak cukup.
 */
class PengamanKoneksiUjiTest extends TestCase
{
    private const DB = ['udd_g2_phpunit', ':memory:'];

    private const PORT = ['3307'];

    private function mysql(array $ubah = []): array
    {
        return $ubah + ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => '3307', 'database' => 'udd_g2_phpunit'];
    }

    public function test_mysql_port_operasional_3306_ditolak_walau_nama_database_uji(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('port');
        PengamanKoneksiUji::periksa($this->mysql(['port' => '3306']), self::DB, self::PORT);
    }

    public function test_mysql_database_bukan_uji_ditolak_walau_port_test(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('database');
        PengamanKoneksiUji::periksa($this->mysql(['database' => 'db_donor_darah_udd']), self::DB, self::PORT);
    }

    public function test_mysql_host_bukan_lokal_ditolak(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('host');
        PengamanKoneksiUji::periksa($this->mysql(['host' => '10.0.0.5']), self::DB, self::PORT);
    }

    public function test_sqlite_file_ditolak(): void
    {
        $this->expectException(RuntimeException::class);
        PengamanKoneksiUji::periksa(['driver' => 'sqlite', 'database' => 'C:/data/produksi.sqlite'], self::DB, self::PORT);
    }

    public function test_driver_lain_ditolak(): void
    {
        $this->expectException(RuntimeException::class);
        PengamanKoneksiUji::periksa(['driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => '5432', 'database' => 'udd_g2_phpunit'], self::DB, self::PORT);
    }

    public function test_mysql_test_3307_dan_sqlite_memori_diterima(): void
    {
        PengamanKoneksiUji::periksa($this->mysql(), self::DB, self::PORT);
        PengamanKoneksiUji::periksa($this->mysql(['host' => 'localhost', 'port' => 3307]), self::DB, self::PORT);
        PengamanKoneksiUji::periksa(['driver' => 'sqlite', 'database' => ':memory:'], self::DB, self::PORT);
        $this->addToAssertionCount(3);
    }
}
