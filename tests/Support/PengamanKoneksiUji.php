<?php

namespace Tests\Support;

use RuntimeException;

/**
 * Menolak koneksi yang tidak boleh di-reset oleh suite test (RefreshDatabase). Hanya SQLite :memory: atau MySQL TEST:
 * host lokal, port yang diizinkan (UDD_DB_TEST_PORT_DIIZINKAN, default 3307), dan database uji yang diizinkan
 * (UDD_DB_TEST_DIIZINKAN). Nama database saja tidak cukup karena server operasional (3306) bisa memiliki nama yang sama.
 */
final class PengamanKoneksiUji
{
    public static function periksa(array $koneksi, array $databaseDiizinkan, array $portDiizinkan): void
    {
        $driver = (string) ($koneksi['driver'] ?? '');
        $database = (string) ($koneksi['database'] ?? '');

        if ($driver === 'sqlite') {
            if ($database !== ':memory:') {
                throw new RuntimeException("Suite test hanya boleh memakai SQLite :memory:, bukan file '{$database}'.");
            }

            return;
        }
        if ($driver !== 'mysql') {
            throw new RuntimeException("Driver '{$driver}' tidak diizinkan untuk suite test.");
        }
        if (! in_array((string) ($koneksi['host'] ?? ''), ['127.0.0.1', 'localhost'], true)) {
            throw new RuntimeException('Suite test MySQL hanya boleh ke host lokal (127.0.0.1/localhost).');
        }
        if (! in_array((string) ($koneksi['port'] ?? ''), array_map('strval', $portDiizinkan), true)) {
            throw new RuntimeException("Suite test MySQL menolak port '".($koneksi['port'] ?? '')."': hanya port TEST yang diizinkan (".implode(',', $portDiizinkan).').');
        }
        if (! in_array($database, $databaseDiizinkan, true)) {
            throw new RuntimeException("Suite test MySQL menolak database '{$database}' (host ".($koneksi['host'] ?? '').', port '.($koneksi['port'] ?? '').'): tidak tercantum di UDD_DB_TEST_DIIZINKAN.');
        }
    }

    /** Port TEST yang diizinkan dari environment (dipisah koma). */
    public static function portDiizinkan(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) (getenv('UDD_DB_TEST_PORT_DIIZINKAN') ?: '3307')))));
    }
}
