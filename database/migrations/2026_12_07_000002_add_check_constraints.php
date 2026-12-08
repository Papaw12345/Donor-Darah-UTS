<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// S4: integritas di level DB, sama dengan aturan validasi Laravel yang sudah ada.
// CHECK hanya dipasang di MySQL (8.0.16+ menegakkan CHECK); SQLite test tidak mendukung ADD CONSTRAINT.
// S5 (jadwal kembar) dijaga di form admin, bukan UNIQUE DB: fixture test lama memakai jadwal kembar.
return new class extends Migration
{
    private const CHECK = [
        ['jadwal_pelayanan', 'chk_jadwal_kapasitas', 'kapasitas > 0'],
        ['jadwal_pelayanan', 'chk_jadwal_jam', 'jam_selesai > jam_mulai'],
        ['unit_komponen_darah', 'chk_unit_tanggal', 'tanggal_kedaluwarsa >= tanggal_pembuatan'],
        ['penyumbangan', 'chk_penyumbangan_volume', 'volume_ml IS NULL OR volume_ml > 0'],
        ['ambang_persediaan', 'chk_ambang_jumlah_minimum', 'jumlah_minimum >= 0'],
        ['seleksi_donor', 'chk_seleksi_nilai', 'berat_badan > 0 AND tekanan_sistolik > 0 AND tekanan_diastolik > 0 AND denyut_nadi > 0 AND suhu_tubuh > 0 AND kadar_hb > 0'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (self::CHECK as [$tabel, $nama, $syarat]) {
                DB::statement("ALTER TABLE `{$tabel}` ADD CONSTRAINT `{$nama}` CHECK ({$syarat})");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (self::CHECK as [$tabel, $nama]) {
                DB::statement("ALTER TABLE `{$tabel}` DROP CHECK `{$nama}`");
            }
        }
    }
};
