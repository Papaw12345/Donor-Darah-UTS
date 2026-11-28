<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M1a: kolom konfigurasi pemicu, snapshot evaluasi, rekam tinjauan, dan hak peninjau.
 * Additive; down() menghapus data audit tinjauan sehingga wajib didahului backup.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pertanyaan_kuesioner', function (Blueprint $table) {
            $table->enum('konfigurasi_pemicu', [
                'BELUM_DIKONFIGURASI',
                'TIDAK_MEMICU',
                'JIKA_YA',
                'JIKA_TIDAK',
                'SELALU',
            ])->default('BELUM_DIKONFIGURASI');
        });

        Schema::table('jawaban_kuesioner', function (Blueprint $table) {
            $table->enum('hasil_evaluasi_pemicu', [
                'MEMICU',
                'TIDAK_MEMICU',
                'TIDAK_DAPAT_DIEVALUASI',
            ])->nullable();
            $table->enum('konfigurasi_pemicu_saat_kirim', [
                'BELUM_DIKONFIGURASI',
                'TIDAK_MEMICU',
                'JIKA_YA',
                'JIKA_TIDAK',
                'SELALU',
            ])->nullable();
        });

        Schema::table('kuesioner_pradonasi', function (Blueprint $table) {
            $table->enum('status_tinjauan', [
                'TIDAK_PERLU',
                'MENUNGGU_TINJAUAN',
                'DILANJUTKAN',
                'DITUNDA',
                'DITOLAK',
                'KEDALUWARSA',
                'DIBATALKAN',
            ])->nullable();
            $table->bigInteger('id_petugas_peninjau')->nullable();
            $table->dateTime('waktu_tinjauan')->nullable();
            $table->text('alasan_tinjauan')->nullable();

            $table->foreign('id_petugas_peninjau')->references('id_petugas')->on('petugas');
        });

        Schema::table('petugas', function (Blueprint $table) {
            $table->boolean('boleh_meninjau_kuesioner')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('petugas', function (Blueprint $table) {
            $table->dropColumn('boleh_meninjau_kuesioner');
        });

        Schema::table('kuesioner_pradonasi', function (Blueprint $table) {
            $table->dropForeign(['id_petugas_peninjau']);
        });

        Schema::table('kuesioner_pradonasi', function (Blueprint $table) {
            $table->dropColumn(['status_tinjauan', 'id_petugas_peninjau', 'waktu_tinjauan', 'alasan_tinjauan']);
        });

        Schema::table('jawaban_kuesioner', function (Blueprint $table) {
            $table->dropColumn(['hasil_evaluasi_pemicu', 'konfigurasi_pemicu_saat_kirim']);
        });

        Schema::table('pertanyaan_kuesioner', function (Blueprint $table) {
            $table->dropColumn('konfigurasi_pemicu');
        });
    }
};
