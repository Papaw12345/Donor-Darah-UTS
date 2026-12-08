<?php
/**
 * C3: importer DATA SINTETIS (KHUSUS TEST) ke database TEST terisolasi. Bukan bagian aplikasi; tidak diusulkan untuk commit.
 * Pemakaian: php import_sintetis.php <folder_csv> <folder_laporan>
 * Mem-boot aplikasi di repository ini (seeder terbaru) dan BERHENTI kecuali koneksi terbukti = udd_g2_test @ 127.0.0.1:3307
 * dengan datadir di folder runtime (env UDD_RUNTIME, bawaan C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME)\poc. Reset deterministik: DELETE semua baris tabel aplikasi (urutan FK terbalik) + AUTO_INCREMENT=1,
 * lalu seeder referensi (wilayah KHUSUS_TEST, pertanyaan, konfigurasi pemicu DRAFT) dan CSV dengan ID eksplisit.
 * Password akun sintetis dibuat acak, hanya disimpan sebagai hash di DB TEST dan plaintext di poc\secrets (tidak dicetak).
 */

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

[$_, $csvDir, $outDir] = $argv + [null, null, null];
if (! $csvDir || ! is_dir($csvDir) || ! $outDir) { fwrite(STDERR, "pakai: php import_sintetis.php <folder_csv> <folder_laporan> [<csv_master_resmi> <sha256_diharapkan>]\n"); exit(2); }

$scratch = getenv('UDD_RUNTIME') ?: 'C:\Users\fawwaz\UAS_BASDAT_DEV_RUNTIME';
$dev = dirname(__DIR__, 3);   // root repository; salinan runtime udd_g2_dev memuat seeder lama
require $dev.'/vendor/autoload.php';
$app = require $dev.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// ---- Guard identitas koneksi (independen dari nama di .env) ----
$id = DB::selectOne('SELECT DATABASE() db, @@port port, @@hostname host, @@datadir datadir');
$expectDatadir = strtolower(str_replace('/', '\\', $scratch.'\poc\mysql\data'));
$ok = app()->environment() !== 'production' && DB::getDriverName() === 'mysql' && $id->db === 'udd_g2_test'
    && (int) $id->port === 3307 && str_starts_with(strtolower(rtrim($id->datadir, '\\')), rtrim($expectDatadir, '\\'));
if (! $ok) { fwrite(STDERR, "BERHENTI: koneksi bukan DB TEST terisolasi (db={$id->db} port={$id->port}).\n"); exit(3); }
echo "Guard OK: db={$id->db} port={$id->port} datadir=scratchpad\\poc\\mysql\\data\n";

// Pakai ulang hash password per peran yang sudah ada, agar login demo tidak berubah (password tidak dibaca/dicetak).
$hashLama = DB::table('akun')->whereIn('peran', ['ADMIN', 'PETUGAS', 'PENDONOR'])->orderBy('id_akun')->get(['peran', 'password_hash'])
    ->unique('peran')->pluck('password_hash', 'peran')->all();

$urutanHapus = ['pemberitahuan', 'jawaban_kuesioner', 'unit_komponen_darah', 'penyumbangan', 'seleksi_donor', 'kuesioner_pradonasi',
    'pemesanan_donor', 'ambang_persediaan', 'jadwal_pelayanan', 'pendonor', 'petugas', 'akun', 'pertanyaan_kuesioner',
    'wilayah_administrasi', 'golongan_darah', 'jenis_komponen_darah'];
foreach ($urutanHapus as $t) {
    // wilayah ber-FK ke dirinya sendiri: hapus dari tingkat terdalam (kode terpanjang) dulu
    $t === 'wilayah_administrasi' ? DB::table($t)->orderByRaw('LENGTH(kode) DESC')->delete() : DB::table($t)->delete(); DB::statement("ALTER TABLE `$t` AUTO_INCREMENT = 1"); }
echo "Reset: ".count($urutanHapus)." tabel dikosongkan\n";

foreach (['WilayahKhususTestSeeder', 'PertanyaanKuesionerSeeder', 'KonfigurasiPemicuDraftSeeder'] as $s) {
    $rc = Artisan::call('db:seed', ['--class' => "Database\\Seeders\\$s", '--force' => true]);
    if ($rc !== 0) { fwrite(STDERR, "Seeder $s gagal\n"); exit(4); }
}

// Mode DEMO (argumen 3 & 4): master wilayah resmi kandidat lewat importer default-deny, target dinyatakan eksplisit.
[$masterCsv, $masterSha] = [$argv[3] ?? null, $argv[4] ?? null];
if ($masterCsv !== null) {
    config(['udd.wilayah_csv' => $masterCsv, 'udd.wilayah_csv_sha256' => $masterSha, 'udd.wilayah_target' => 'mysql@3307/udd_g2_test']);
    $rc = Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\WilayahKepmendagriSeeder', '--force' => true]);
    echo trim(Artisan::output()), "\n";
    if ($rc !== 0) { fwrite(STDERR, "Master wilayah resmi gagal dimuat\n"); exit(6); }
}

$baca = function (string $t) use ($csvDir): array {
    $f = fopen("$csvDir/$t.csv", 'r'); $head = fgetcsv($f, escape: ''); $rows = [];
    while (($r = fgetcsv($f, escape: '')) !== false) { $rows[] = array_map(fn ($v) => $v === '' ? null : $v, array_combine($head, $r)); }
    fclose($f); return $rows;
};

if (count($hashLama) === 3) {
    $hash = $hashLama;
    echo "Password: hash lama dipakai ulang (login tidak berubah)\n";
} else {
    $pw = ['PETUGAS' => Str::password(20), 'PENDONOR' => Str::password(20), 'ADMIN' => Str::password(20)];
    $hash = array_map(fn ($p) => Hash::make($p), $pw);
    $secret = $scratch.'\poc\secrets\sintetis_passwords.txt';
    file_put_contents($secret, "KHUSUS TEST udd_g2_test @3307 — jangan dipakai di tempat lain\n"
        ."ADMIN admin@udd.test {$pw['ADMIN']}\nPETUGAS petugas1..6@udd.test {$pw['PETUGAS']}\n"
        ."PENDONOR pendonor@udd.test (dan nama.belakang@contoh.test) {$pw['PENDONOR']}\n");
    echo "Password: akun baru, password acak ditulis ke poc\\secrets (tidak dicetak)\n";
}

$jawabanCount = 0;
DB::transaction(function () use ($baca, $hash, &$jawabanCount) {
    $tabel = ['golongan_darah', 'jenis_komponen_darah', 'akun', 'petugas', 'pendonor', 'jadwal_pelayanan', 'pemesanan_donor',
        'kuesioner_pradonasi', 'seleksi_donor', 'penyumbangan', 'unit_komponen_darah', 'ambang_persediaan', 'pemberitahuan'];
    $pertanyaan = DB::table('pertanyaan_kuesioner')->where('status_aktif', true)->orderBy('urutan')->get(['id_pertanyaan', 'urutan', 'konfigurasi_pemicu', 'jenis_jawaban']);
    if ($pertanyaan->count() !== 41 || $pertanyaan->contains(fn ($p) => $p->konfigurasi_pemicu === 'BELUM_DIKONFIGURASI' || $p->jenis_jawaban !== 'YA_TIDAK')) {
        throw new RuntimeException('Pertanyaan aktif tidak sesuai asumsi (41 YA_TIDAK terkonfigurasi DRAFT).');
    }
    foreach ($tabel as $t) {
        $rows = $baca($t);
        if ($t === 'akun') { foreach ($rows as &$r) { $r['password_hash'] = $hash[$r['peran']]; } unset($r); }
        $jawaban = [];
        if ($t === 'kuesioner_pradonasi') {
            foreach ($rows as &$r) {
                foreach ($pertanyaan as $p) {   // AMAN: tidak ada jawaban yang memicu; MEMICU: butir_pemicu (urutan) dijawab memicu
                    $memicu = $r['pola_jawaban'] === 'MEMICU' && (int) $r['butir_pemicu'] === (int) $p->urutan;
                    $nilaiMemicu = $p->konfigurasi_pemicu === 'JIKA_TIDAK' ? 'TIDAK' : 'YA';
                    $jawaban[] = ['id_kuesioner' => $r['id_kuesioner'], 'id_pertanyaan' => $p->id_pertanyaan,
                        'jawaban' => $memicu ? $nilaiMemicu : ($nilaiMemicu === 'YA' ? 'TIDAK' : 'YA'),
                        'hasil_evaluasi_pemicu' => $memicu ? 'MEMICU' : 'TIDAK_MEMICU', 'konfigurasi_pemicu_saat_kirim' => $p->konfigurasi_pemicu];
                }
                unset($r['pola_jawaban'], $r['butir_pemicu']);
            }
            unset($r);
        }
        foreach (array_chunk($rows, 500) as $c) { DB::table($t)->insert($c); }
        foreach (array_chunk($jawaban, 1000) as $c) { DB::table('jawaban_kuesioner')->insert($c); }
        $jawabanCount += count($jawaban);
    }
    DB::table('akun')->insert(['email' => 'admin@udd.test', 'password_hash' => $hash['ADMIN'], 'peran' => 'ADMIN', 'status_akun' => 'AKTIF']);
});

// ---- Verifikasi pasca-impor (SELECT saja) ----
$counts = [];
foreach (array_reverse($urutanHapus) as $t) { $counts[$t] = DB::table($t)->count(); }
$cek = [
    'orphan_pemesanan_pendonor' => 'SELECT COUNT(*) n FROM pemesanan_donor p LEFT JOIN pendonor d USING(id_pendonor) WHERE d.id_pendonor IS NULL',
    'orphan_unit_penyumbangan' => 'SELECT COUNT(*) n FROM unit_komponen_darah u LEFT JOIN penyumbangan y USING(id_penyumbangan) WHERE y.id_penyumbangan IS NULL',
    'snapshot_bukan_kelurahan' => "SELECT COUNT(*) n FROM pemesanan_donor p LEFT JOIN wilayah_administrasi w ON w.kode=p.kode_kelurahan_saat_pesan WHERE p.kode_kelurahan_saat_pesan IS NOT NULL AND (w.kode IS NULL OR w.tingkat<>'KELURAHAN_DESA')",
    'domisili_pendonor_bukan_kelurahan' => "SELECT COUNT(*) n FROM pendonor p LEFT JOIN wilayah_administrasi w ON w.kode=p.kode_kelurahan WHERE p.kode_kelurahan IS NOT NULL AND (w.kode IS NULL OR w.tingkat<>'KELURAHAN_DESA')",
    'rantai_wilayah_tidak_4_tingkat' => "SELECT COUNT(*) n FROM wilayah_administrasi kel LEFT JOIN wilayah_administrasi kec ON kec.kode=kel.kode_induk LEFT JOIN wilayah_administrasi kab ON kab.kode=kec.kode_induk LEFT JOIN wilayah_administrasi prov ON prov.kode=kab.kode_induk WHERE kel.tingkat='KELURAHAN_DESA' AND (prov.kode IS NULL OR prov.tingkat<>'PROVINSI' OR kab.tingkat<>'KABUPATEN_KOTA' OR kec.tingkat<>'KECAMATAN')",
    'checkin_di_luar_jam' => 'SELECT COUNT(*) n FROM pemesanan_donor p JOIN jadwal_pelayanan j USING(id_jadwal) WHERE p.waktu_checkin IS NOT NULL AND (p.waktu_checkin < TIMESTAMP(j.tanggal,j.jam_mulai) OR p.waktu_checkin > TIMESTAMP(j.tanggal,j.jam_selesai))',
    'unit_gol_beda_pendonor' => 'SELECT COUNT(*) n FROM unit_komponen_darah u JOIN penyumbangan y USING(id_penyumbangan) JOIN seleksi_donor s USING(id_seleksi) JOIN pemesanan_donor p USING(id_pemesanan) JOIN pendonor d USING(id_pendonor) WHERE u.id_golongan_darah<>d.id_golongan_darah',
    'distribusi_sebelum_lulus_atau_lewat_kdl' => 'SELECT COUNT(*) n FROM unit_komponen_darah WHERE waktu_distribusi IS NOT NULL AND (waktu_distribusi < waktu_pelulusan OR DATE(waktu_distribusi) > tanggal_kedaluwarsa)',
    'kuesioner_jawaban_bukan_41' => 'SELECT COUNT(*) n FROM (SELECT k.id_kuesioner FROM kuesioner_pradonasi k LEFT JOIN jawaban_kuesioner j USING(id_kuesioner) GROUP BY k.id_kuesioner HAVING COUNT(j.id_jawaban)<>41) x',
    'menunggu_tinjauan_dengan_kode' => "SELECT COUNT(*) n FROM kuesioner_pradonasi k JOIN pemesanan_donor p USING(id_pemesanan) WHERE k.status_tinjauan='MENUNGGU_TINJAUAN' AND (p.kode_checkin IS NOT NULL OR p.status_pemesanan<>'TERJADWAL')",
    'pemberitahuan_dibaca_sebelum_dibuat' => 'SELECT COUNT(*) n FROM pemberitahuan WHERE waktu_dibaca < waktu_dibuat',
    'status_tinjauan_vs_memicu' => "SELECT COUNT(*) n FROM kuesioner_pradonasi k WHERE (k.status_tinjauan='TIDAK_PERLU') = EXISTS(SELECT 1 FROM jawaban_kuesioner j WHERE j.id_kuesioner=k.id_kuesioner AND j.hasil_evaluasi_pemicu='MEMICU')",
];
$hasilCek = [];
foreach ($cek as $k => $sql) { $hasilCek[$k] = (int) DB::selectOne($sql)->n; }
$lapor = ['label' => 'DATA SINTETIS KHUSUS TEST — bukan data/temuan operasional UDD', 'db' => $id->db, 'port' => (int) $id->port,
    'jumlah_baris' => $counts, 'cek_integritas_harus_0' => $hasilCek, 'jawaban_disisipkan' => $jawabanCount];
@mkdir($outDir, 0777, true);
file_put_contents("$outDir/C3_import_sintetis_hasil.json", json_encode($lapor, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo json_encode($lapor, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";
exit(array_sum($hasilCek) === 0 ? 0 : 5);
