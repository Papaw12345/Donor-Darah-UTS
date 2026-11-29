<?php

return [
    /*
     * Domisili administratif (provinsi s.d. kelurahan/desa) wajib diisi saat registrasi/ubah profil.
     * Default false = mode transisi: isian opsional tetapi tetap divalidasi bila diisi.
     * Hanya berlaku bila master wilayah_administrasi sudah berisi kelurahan/desa (lihat DomisiliWilayah::wajib()),
     * sehingga registrasi tidak pernah terkunci oleh master yang kosong.
     */
    'domisili_wajib' => env('UDD_DOMISILI_WAJIB', false),

    /*
     * Nama database yang SECARA EKSPLISIT boleh menerima seeder data KHUSUS TEST (dipisah koma).
     * Default hanya ':memory:' (SQLite in-memory PHPUnit). Database aplikasi tidak pernah tercantum secara default.
     */
    /* Importer master wilayah resmi (WilayahKepmendagriSeeder): CSV + SHA-256 wajib; production perlu izin eksplisit. */
    'wilayah_csv' => env('UDD_WILAYAH_CSV'),
    'wilayah_csv_sha256' => env('UDD_WILAYAH_CSV_SHA256'),
    'wilayah_izin_produksi' => env('UDD_WILAYAH_IZIN_PRODUKSI', false),
    // Identitas koneksi tujuan yang wajib cocok, mis. "mysql@3307/udd_g2_test". Tanpa nilai = impor ditolak (default-deny).
    'wilayah_target' => env('UDD_WILAYAH_TARGET'),

    'db_test_diizinkan' => array_values(array_filter(array_map('trim', explode(',', (string) env('UDD_DB_TEST_DIIZINKAN', ':memory:'))))),
];
