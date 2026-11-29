<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master wilayah administrasi (provinsi -> kabupaten/kota -> kecamatan -> kelurahan/desa).
 * Panjang kode 13 = format Kepmendagri "PP.KK.CC.DDDD" (diverifikasi dari Lampiran Kepmendagri 300.2.2-2138/2025).
 * sumber_data membedakan data resmi dari master uji (KHUSUS_TEST).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wilayah_administrasi', function (Blueprint $table) {
            $table->string('kode', 13)->primary();
            $table->string('nama', 100);
            $table->enum('tingkat', ['PROVINSI', 'KABUPATEN_KOTA', 'KECAMATAN', 'KELURAHAN_DESA']);
            $table->string('kode_induk', 13)->nullable();
            $table->string('sumber_data', 60);

            $table->index('kode_induk');
            $table->foreign('kode_induk')->references('kode')->on('wilayah_administrasi')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wilayah_administrasi');
    }
};
