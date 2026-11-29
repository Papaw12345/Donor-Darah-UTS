<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aditif: domisili administratif pendonor (nullable untuk data lama) dan snapshot domisili saat pemesanan.
 * Tidak ada backfill: pemesanan lama tetap NULL (bukan dianggap berasal dari domisili terkini).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pendonor', function (Blueprint $table) {
            $table->string('kode_kelurahan', 13)->nullable()->after('alamat');
            $table->foreign('kode_kelurahan')->references('kode')->on('wilayah_administrasi')->restrictOnDelete();
        });

        Schema::table('pemesanan_donor', function (Blueprint $table) {
            $table->string('kode_kelurahan_saat_pesan', 13)->nullable()->after('status_pemesanan');
            $table->foreign('kode_kelurahan_saat_pesan')->references('kode')->on('wilayah_administrasi')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pemesanan_donor', function (Blueprint $table) {
            $table->dropForeign(['kode_kelurahan_saat_pesan']);
            $table->dropColumn('kode_kelurahan_saat_pesan');
        });

        Schema::table('pendonor', function (Blueprint $table) {
            $table->dropForeign(['kode_kelurahan']);
            $table->dropColumn('kode_kelurahan');
        });
    }
};
