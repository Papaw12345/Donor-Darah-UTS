<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Master wilayah KHUSUS TEST. Kode berawalan 'T8'/'T9' sengaja BUKAN kode Kemendagri (kode resmi seluruhnya numerik).
 * Tidak dipanggil oleh DatabaseSeeder dan menolak berjalan di lingkungan production.
 */
class WilayahKhususTestSeeder extends Seeder
{
    public const SUMBER = 'KHUSUS_TEST';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('WilayahKhususTestSeeder tidak boleh dijalankan di production.');
        }

        // APP_ENV saja tidak cukup: nama database aktif harus tercantum eksplisit di udd.db_test_diizinkan.
        $database = DB::connection()->getDatabaseName();
        if (! in_array($database, (array) config('udd.db_test_diizinkan', []), true)) {
            throw new RuntimeException("WilayahKhususTestSeeder: database '{$database}' tidak diizinkan sebagai database TEST (UDD_DB_TEST_DIIZINKAN).");
        }

        $rows = [
            ['T9', 'Provinsi Uji Satu', 'PROVINSI', null],
            ['T9.01', 'Kota Uji Satu', 'KABUPATEN_KOTA', 'T9'],
            ['T9.01.01', 'Kecamatan Uji A', 'KECAMATAN', 'T9.01'],
            ['T9.01.01.0001', 'Kelurahan Uji A1', 'KELURAHAN_DESA', 'T9.01.01'],
            ['T9.01.01.0002', 'Kelurahan Uji A2', 'KELURAHAN_DESA', 'T9.01.01'],
            ['T9.01.02', 'Kecamatan Uji B', 'KECAMATAN', 'T9.01'],
            ['T9.01.02.0001', 'Kelurahan Uji B1', 'KELURAHAN_DESA', 'T9.01.02'],
            ['T9.01.02.0002', 'Kelurahan Uji B2', 'KELURAHAN_DESA', 'T9.01.02'],
            ['T9.02', 'Kabupaten Uji Dua', 'KABUPATEN_KOTA', 'T9'],
            ['T9.02.01', 'Kecamatan Uji C', 'KECAMATAN', 'T9.02'],
            ['T9.02.01.2001', 'Desa Uji C1', 'KELURAHAN_DESA', 'T9.02.01'],
            ['T8', 'Provinsi Uji Dua', 'PROVINSI', null],
            ['T8.01', 'Kota Uji Tiga', 'KABUPATEN_KOTA', 'T8'],
            ['T8.01.01', 'Kecamatan Uji D', 'KECAMATAN', 'T8.01'],
            ['T8.01.01.0001', 'Kelurahan Uji D1', 'KELURAHAN_DESA', 'T8.01.01'],
        ];

        DB::transaction(function () use ($rows): void {
            foreach ($rows as [$kode, $nama, $tingkat, $induk]) {
                DB::table('wilayah_administrasi')->updateOrInsert(
                    ['kode' => $kode],
                    ['nama' => $nama, 'tingkat' => $tingkat, 'kode_induk' => $induk, 'sumber_data' => self::SUMBER]
                );
            }
        });
    }
}
