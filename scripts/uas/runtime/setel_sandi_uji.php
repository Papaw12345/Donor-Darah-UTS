<?php
/*
 * Menyetel ulang sandi akun uji di database TEST (udd_g2_test, port 3307) dari file rahasia milik pemilik.
 * Format file, satu akun per baris, dipisah spasi:  PERAN email sandi   (PERAN = ADMIN | PETUGAS | PENDONOR)
 * Sandi hanya dibaca dari file dan langsung di-hash; tidak pernah dicetak.
 * Pemakaian (dari folder repository):  php scripts/uas/runtime/setel_sandi_uji.php <path file rahasia>
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$file = $argv[1] ?? null;
if (! $file || ! is_readable($file)) {
    fwrite(STDERR, "File rahasia tidak ditemukan atau tidak bisa dibaca.\n");
    exit(2);
}

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$koneksi = config('database.connections.'.config('database.default'));
if (($koneksi['database'] ?? null) !== 'udd_g2_test' || (string) ($koneksi['port'] ?? '') !== '3307') {
    fwrite(STDERR, "Dibatalkan: koneksi aplikasi bukan database TEST udd_g2_test port 3307.\n");
    exit(3);
}

$gagal = 0;
foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $baris) {
    $kolom = preg_split('/\s+/', trim($baris));
    if (count($kolom) < 3 || ! in_array($kolom[0], ['ADMIN', 'PETUGAS', 'PENDONOR'], true)) {
        continue;
    }
    [$peran, $email, $sandi] = $kolom;
    $n = DB::table('akun')->where('email', $email)->where('peran', $peran)->where('status_akun', 'AKTIF')
        ->update(['password_hash' => Hash::make($sandi)]);
    echo ($n === 1 ? 'OK    ' : 'GAGAL ')."$peran $email".($n === 1 ? '' : ' (akun aktif dengan peran ini tidak ada)')."\n";
    $gagal += $n === 1 ? 0 : 1;
}
exit($gagal ? 1 : 0);
