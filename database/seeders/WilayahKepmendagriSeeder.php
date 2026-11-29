<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Importer master wilayah RESMI dari CSV kandidat hasil verifikasi lampiran Kepmendagri 300.2.2-2138/2025
 * (kolom: kode,nama,tingkat,kode_induk,sumber_data). Tidak dipanggil DatabaseSeeder.
 * Syarat: path CSV (UDD_WILAYAH_CSV) + SHA-256 yang cocok (UDD_WILAYAH_CSV_SHA256); di production hanya bila
 * UDD_WILAYAH_IZIN_PRODUKSI=true. Seluruh file divalidasi dulu; impor dalam satu transaksi (idempoten, upsert per kode).
 */
class WilayahKepmendagriSeeder extends Seeder
{
    private const POLA = [
        'PROVINSI' => '/^\d{2}$/',
        'KABUPATEN_KOTA' => '/^\d{2}\.\d{2}$/',
        'KECAMATAN' => '/^\d{2}\.\d{2}\.\d{2}$/',
        'KELURAHAN_DESA' => '/^\d{2}\.\d{2}\.\d{2}\.\d{4}$/',
    ];

    /**
     * Identitas koneksi TUJUAN yang dibaca dari server/koneksi aktif (bukan dari .env):
     * MySQL -> "mysql@{port}/{database}", lainnya -> "{driver}/{database}".
     */
    public static function identitasKoneksi(): string
    {
        $koneksi = DB::connection();
        if ($koneksi->getDriverName() === 'mysql') {
            $s = $koneksi->selectOne('SELECT @@port AS p, DATABASE() AS d');

            return "mysql@{$s->p}/{$s->d}";
        }

        return $koneksi->getDriverName().'/'.$koneksi->getDatabaseName();
    }

    public function run(): void
    {
        // Default-deny di SEMUA environment (termasuk local): target harus dinyatakan eksplisit dan sama persis dengan koneksi aktif.
        $target = (string) config('udd.wilayah_target');
        $aktual = self::identitasKoneksi();
        if ($target === '' || ! hash_equals($target, $aktual)) {
            throw new RuntimeException("WilayahKepmendagriSeeder: target koneksi tidak dinyatakan atau tidak cocok (UDD_WILAYAH_TARGET='{$target}', aktual='{$aktual}').");
        }
        if (app()->environment('production') && ! config('udd.wilayah_izin_produksi', false)) {
            throw new RuntimeException('WilayahKepmendagriSeeder: impor ke production memerlukan UDD_WILAYAH_IZIN_PRODUKSI=true.');
        }

        $path = (string) config('udd.wilayah_csv');
        if ($path === '' || ! is_file($path)) {
            throw new RuntimeException("WilayahKepmendagriSeeder: file CSV tidak ditemukan ({$path}).");
        }
        if (! hash_equals(strtolower((string) config('udd.wilayah_csv_sha256')), hash_file('sha256', $path))) {
            throw new RuntimeException('WilayahKepmendagriSeeder: SHA-256 CSV tidak cocok dengan UDD_WILAYAH_CSV_SHA256.');
        }

        $baris = $this->bacaDanValidasi($path);

        DB::transaction(function () use ($baris): void {
            foreach (array_keys(self::POLA) as $tingkat) {   // induk selalu dimuat sebelum anak
                $rows = array_values(array_filter($baris, fn ($r) => $r['tingkat'] === $tingkat));
                foreach (array_chunk($rows, 1000) as $chunk) {
                    DB::table('wilayah_administrasi')->upsert($chunk, ['kode'], ['nama', 'tingkat', 'kode_induk', 'sumber_data']);
                }
            }
        });

        $this->command?->info('Master wilayah resmi dimuat: '.count($baris).' baris.');
    }

    private function bacaDanValidasi(string $path): array
    {
        $f = fopen($path, 'r');
        $kepala = fgetcsv($f, escape: '');
        if ($kepala !== ['kode', 'nama', 'tingkat', 'kode_induk', 'sumber_data']) {
            throw new RuntimeException('WilayahKepmendagriSeeder: header CSV tidak sesuai.');
        }
        $baris = [];
        while (($r = fgetcsv($f, escape: '')) !== false) {
            [$kode, $nama, $tingkat, $induk, $sumber] = $r;
            $pola = self::POLA[$tingkat] ?? null;
            $indukHarapan = $tingkat === 'PROVINSI' ? '' : substr($kode, 0, strrpos($kode, '.'));
            if ($pola === null || ! preg_match($pola, $kode) || trim($nama) === '' || mb_strlen($nama) > 100
                || $induk !== $indukHarapan || $sumber === '' || isset($baris[$kode])) {
                fclose($f);
                throw new RuntimeException("WilayahKepmendagriSeeder: baris tidak valid untuk kode '{$kode}'.");
            }
            $baris[$kode] = ['kode' => $kode, 'nama' => $nama, 'tingkat' => $tingkat, 'kode_induk' => $induk === '' ? null : $induk, 'sumber_data' => $sumber];
        }
        fclose($f);
        foreach ($baris as $kode => $r) {
            if ($r['kode_induk'] !== null && ! isset($baris[$r['kode_induk']])) {
                throw new RuntimeException("WilayahKepmendagriSeeder: induk '{$r['kode_induk']}' dari '{$kode}' tidak ada di CSV.");
            }
        }

        return $baris;
    }
}
