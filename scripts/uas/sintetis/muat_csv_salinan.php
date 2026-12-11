<?php
/**
 * Memuat CSV dummy (database/data/dummy_uas_5tahun) ke SATU database lokal milik sendiri, di mesin mana pun.
 * Berbeda dengan import_sintetis.php yang hanya mau jalan di udd_g2_test @ 3307 milik Fawwaz.
 * ISI TABEL DIHAPUS lebih dulu, jadi jangan arahkan ke database yang berisi data yang mau dipertahankan.
 *
 * Syarat: database sudah dimigrasi (php artisan migrate) dan wilayah_administrasi serta pertanyaan_kuesioner
 * sudah terisi (WilayahKepmendagriSeeder, PertanyaanKuesionerSeeder, KonfigurasiPemicuDraftSeeder).
 * Pakai: php scripts/uas/sintetis/muat_csv_salinan.php <nama_database> --hapus-isi-tabel [folder_csv]
 * Kredensial dibaca dari .env (DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD). Akun dummy diberi hash yang tidak bisa dipakai login.
 */
[$_, $db, $konfirmasi, $dir] = $argv + [null, null, null, null];
$root = dirname(__DIR__, 3);
$dir = $dir ?: $root.'/database/data/dummy_uas_5tahun';
if (! $db || $konfirmasi !== '--hapus-isi-tabel' || ! is_dir($dir)) { fwrite(STDERR, "pakai: php muat_csv_salinan.php <nama_database> --hapus-isi-tabel [folder_csv]\n"); exit(2); }
$env = [];
foreach (file($root.'/.env', FILE_IGNORE_NEW_LINES) as $l) { if (preg_match('/^([A-Z_]+)=(.*)$/', $l, $m)) $env[$m[1]] = trim($m[2], "\"'"); }
$pdo = new PDO("mysql:host={$env['DB_HOST']};port={$env['DB_PORT']};dbname=$db;charset=utf8mb4", $env['DB_USERNAME'], $env['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
echo "Target: $db @ {$env['DB_HOST']}:{$env['DB_PORT']}\n";
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
$urut = ['golongan_darah','jenis_komponen_darah','akun','petugas','pendonor','jadwal_pelayanan','pemesanan_donor','kuesioner_pradonasi','seleksi_donor','penyumbangan','unit_komponen_darah','ambang_persediaan','pemberitahuan'];
$pdo->exec('DELETE FROM jawaban_kuesioner');
foreach (array_reverse($urut) as $x) $pdo->exec("DELETE FROM `$x`");
$sisip = function (string $t, array $kol, array $baris) use ($pdo) {
    foreach (array_chunk($baris, 150) as $c) {
        $ph = '('.implode(',', array_fill(0, count($kol), '?')).')';
        $pdo->prepare("INSERT INTO `$t` (`".implode('`,`', $kol).'`) VALUES '.implode(',', array_fill(0, count($c), $ph)))->execute(array_merge(...$c));
    }
};
$pert = $pdo->query('SELECT id_pertanyaan, urutan, konfigurasi_pemicu FROM pertanyaan_kuesioner WHERE status_aktif=1 ORDER BY urutan')->fetchAll(PDO::FETCH_OBJ);
if (count($pert) !== 41) { fwrite(STDERR, 'Pertanyaan aktif harus 41, ada '.count($pert).". Jalankan PertanyaanKuesionerSeeder dan KonfigurasiPemicuDraftSeeder dulu.\n"); exit(3); }
foreach ($urut as $t) {
    $f = fopen("$dir/$t.csv", 'r'); $h = fgetcsv($f, 0, ',', '"', ''); $baris = []; $jaw = [];
    while (($r = fgetcsv($f, 0, ',', '"', '')) !== false) {
        $a = array_combine($h, array_map(fn ($v) => $v === '' ? null : $v, $r));
        if ($t === 'akun') $a['password_hash'] = '!tidak-bisa-login';
        if ($t === 'kuesioner_pradonasi') {
            foreach ($pert as $p) {
                $memicu = $a['pola_jawaban'] === 'MEMICU' && (int) $a['butir_pemicu'] === (int) $p->urutan;
                $nm = $p->konfigurasi_pemicu === 'JIKA_TIDAK' ? 'TIDAK' : 'YA';
                $jaw[] = [$a['id_kuesioner'], $p->id_pertanyaan, $memicu ? $nm : ($nm === 'YA' ? 'TIDAK' : 'YA'), $memicu ? 'MEMICU' : 'TIDAK_MEMICU', $p->konfigurasi_pemicu];
            }
            unset($a['pola_jawaban'], $a['butir_pemicu']);
        }
        $baris[] = array_values($a);
    }
    fclose($f);
    $sisip($t, array_keys($a), $baris); echo "$t: ".count($baris)."\n";
    if ($jaw) { $sisip('jawaban_kuesioner', ['id_kuesioner','id_pertanyaan','jawaban','hasil_evaluasi_pemicu','konfigurasi_pemicu_saat_kirim'], $jaw); echo 'jawaban_kuesioner: '.count($jaw)."\n"; }
}
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
