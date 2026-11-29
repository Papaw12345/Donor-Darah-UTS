<?php

namespace Tests\Concerns;

use Database\Seeders\WilayahKhususTestSeeder;

/** Master wilayah KHUSUS_TEST + field domisili sah untuk payload registrasi/profil di test lama (Gerbang 2). */
trait MenggunakanWilayahUji
{
    protected function seedWilayahUji(): void
    {
        $this->seed(WilayahKhususTestSeeder::class);
    }

    protected function wilayahFields(): array
    {
        return [
            'kode_provinsi' => 'T9',
            'kode_kabupaten_kota' => 'T9.01',
            'kode_kecamatan' => 'T9.01.01',
            'kode_kelurahan' => 'T9.01.01.0001',
        ];
    }
}
