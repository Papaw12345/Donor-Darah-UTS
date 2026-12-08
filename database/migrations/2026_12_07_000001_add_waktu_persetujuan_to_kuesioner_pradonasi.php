<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aditif: waktu pendonor menyetujui informed consent (Permenkes 91/2015 Lampiran hlm. 54 g, hlm. 66).
 * Nullable untuk data lama yang dibuat sebelum persetujuan dicatat; tidak ada backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kuesioner_pradonasi', function (Blueprint $table) {
            $table->dateTime('waktu_persetujuan')->nullable()->after('waktu_pengisian');
        });
    }

    public function down(): void
    {
        Schema::table('kuesioner_pradonasi', function (Blueprint $table) {
            $table->dropColumn('waktu_persetujuan');
        });
    }
};
