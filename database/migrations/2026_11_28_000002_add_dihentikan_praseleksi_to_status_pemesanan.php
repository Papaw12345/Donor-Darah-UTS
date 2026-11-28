<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M1b (S2): menambah DIHENTIKAN_PRASELEKSI di AKHIR daftar ENUM status_pemesanan.
 *
 * MySQL 8.4 Online DDL hanya menyatakan penambahan anggota di AKHIR daftar dapat INSTANT/INPLACE
 * bila ukuran penyimpanan tetap (https://dev.mysql.com/doc/refman/8.4/en/innodb-online-ddl-operations.html#online-ddl-column-syntax-notes),
 * sehingga ->instant() hanya dipakai di up(). Penghapusan anggota tidak didokumentasikan sebagai INSTANT;
 * down() membiarkan MySQL memilih algoritma (dapat berupa salinan tabel).
 * Laravel change() wajib menulis ulang seluruh modifier (https://laravel.com/docs/13.x/migrations#modifying-columns).
 *
 * Kompatibilitas MySQL 8.4: BELUM DIVERIFIKASI pada instance MySQL terisolasi.
 */
return new class extends Migration
{
    private const STATUS_LAMA = ['TERJADWAL', 'CHECK_IN', 'SELESAI', 'DIBATALKAN', 'TIDAK_HADIR'];

    public function up(): void
    {
        $this->ubahEnum([...self::STATUS_LAMA, 'DIHENTIKAN_PRASELEKSI'], instant: true);
    }

    public function down(): void
    {
        $this->tolakBilaAdaStatusPraseleksi();

        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            $this->ubahEnum(self::STATUS_LAMA, instant: false);

            return;
        }

        // ALTER TABLE menyebabkan implicit commit sehingga hitungan di atas tidak atomik terhadap ALTER.
        // Mode ketat di sesi ini membuat ALTER gagal (bukan menyimpan '' seperti mode non-ketat)
        // bila masih ada baris DIHENTIKAN_PRASELEKSI yang masuk setelah pemeriksaan.
        // Rollback produksi tetap harus dalam mode maintenance dan didahului backup.
        $sqlModeAsal = DB::scalar('SELECT @@SESSION.sql_mode');

        try {
            DB::statement("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
            $this->ubahEnum(self::STATUS_LAMA, instant: false);
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$sqlModeAsal]);
        }
    }

    private function tolakBilaAdaStatusPraseleksi(): void
    {
        $jumlah = DB::table('pemesanan_donor')
            ->where('status_pemesanan', 'DIHENTIKAN_PRASELEKSI')
            ->count();

        if ($jumlah > 0) {
            throw new RuntimeException(
                "Rollback dibatalkan: {$jumlah} pemesanan berstatus DIHENTIKAN_PRASELEKSI. "
                .'Backup dan putuskan status baris tersebut secara manual sebelum rollback.'
            );
        }
    }

    private function ubahEnum(array $nilai, bool $instant): void
    {
        Schema::table('pemesanan_donor', function (Blueprint $table) use ($nilai, $instant) {
            $kolom = $table->enum('status_pemesanan', $nilai)->default('TERJADWAL');

            if ($instant && Schema::getConnection()->getDriverName() === 'mysql') {
                $kolom->instant();
            }

            $kolom->change();
        });
    }
};
