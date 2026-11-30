<?php

namespace App\Http\Controllers;

use App\Support\Dw\AnalitikDw;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PDOException;

/** Halaman Analisis Pelayanan Donor dan Persediaan Darah (ADMIN): membaca data warehouse (koneksi `dw`, akun baca-saja). */
class AdminAnalitikController extends Controller
{
    private const TURUNAN = ['cakupan' => 'kota', 'kota' => 'kecamatan', 'kecamatan' => 'kelurahan'];

    private const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    public function index(Request $request): View
    {
        $v = $request->validate([
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
            'abo' => ['nullable', Rule::in(['A', 'B', 'AB', 'O'])],
            'level' => ['nullable', Rule::in(AnalitikDw::LEVEL_WILAYAH)],
            'induk' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z0-9_.\-]+$/'],
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $tahun = isset($v['tahun']) ? (int) $v['tahun'] : null;
        $abo = $v['abo'] ?? null;
        $induk = $v['induk'] ?? null;
        $level = ($v['level'] ?? 'cakupan') !== 'cakupan' && $induk !== null ? $v['level'] : 'cakupan';
        $filter = ['tahun' => $tahun, 'abo' => $abo, 'level' => $level, 'induk' => $level === 'cakupan' ? null : $induk];

        try {
            $dw = new AnalitikDw;
            $etl = $dw->etlTerakhir();
            // acuan "bulan berjalan / mendatang" = waktu data terakhir diperbarui, bukan jam server
            $acuan = $etl ? CarbonImmutable::parse($etl->selesai) : CarbonImmutable::now('Asia/Jakarta');
            $periode = $this->periode($tahun, $dw->tahunTersedia(), $acuan);
            $rentang = $dw->rentangPersediaan();
            $tanggal = $v['tanggal'] ?? $rentang['akhir'];
            $trenF1 = $dw->trenPelayanan($tahun);
            $trenF4 = $dw->trenPenyumbangan($tahun, $abo);
            $dataSintetis = $etl && str_contains((string) $etl->catatan, 'SINTETIS');
            // rincian wilayah tanpa penggabungan: konfigurasi server + data warehouse sintetis + bukan production (tidak lewat URL)
            $rincianLengkap = config('udd.analitik_rincian_lengkap') === true && ! app()->isProduction() && $dataSintetis;
            $jalur = $this->jalur($dw, $level, $filter['induk']);

            return view('admin.analitik', [
                'tersedia' => true,
                'filter' => $filter,
                'etl' => $etl,
                'dataSintetis' => $dataSintetis,
                'rincianLengkap' => $rincianLengkap,
                'tahunTersedia' => $dw->tahunTersedia(),
                'pelayanan' => $dw->pelayanan($tahun),
                'penyumbangan' => $dw->penyumbangan($tahun, $abo),
                'trenPelayanan' => array_map(fn ($p) => $p + [
                    'pendaftaran' => $trenF1[$p['kunci']]['pendaftaran'] ?? ($p['status'] === 'akan_datang' ? null : 0),
                    'hadir' => $trenF1[$p['kunci']]['hadir'] ?? ($p['status'] === 'akan_datang' ? null : 0),
                ], $periode),
                'trenPenyumbangan' => array_map(fn ($p) => $p + [
                    'berhasil' => $trenF4[$p['kunci']] ?? ($p['status'] === 'akan_datang' ? null : 0),
                ], $periode),
                'golongan' => $dw->distribusiGolongan($tahun, $abo),
                'wilayah' => $rincianLengkap
                    ? $dw->wilayah($level, $filter['induk'], true)
                    : $this->wilayahAman($dw, $level, $filter['induk'], $jalur),
                'jalurWilayah' => $jalur,
                'kotaFokus' => $dw->namaKotaFokus(),
                'levelTurunan' => self::TURUNAN[$level] ?? null,
                'rentangPersediaan' => $rentang,
                'tanggalPersediaan' => $tanggal,
                'persediaan' => $tanggal ? $dw->persediaan($tanggal, $abo) : [],
                'persediaanAkhirBulan' => $tanggal ? $dw->persediaanAkhirBulan((int) substr($tanggal, 0, 4), $abo) : [],
                'ambangPrivasi' => AnalitikDw::AMBANG_PRIVASI,
                'namaBulan' => self::BULAN,
            ]);
        } catch (QueryException|PDOException $e) {
            report($e); // dicatat di log aplikasi (tanpa kredensial); halaman tetap 200 dengan status yang jelas

            return view('admin.analitik', ['tersedia' => false, 'filter' => $filter]);
        }
    }

    /**
     * Daftar periode tren. status: lengkap | berjalan (periode data terakhir, belum penuh) | akan_datang (setelah data diperbarui).
     * Periode lengkap tanpa baris = 0 kejadian; periode akan_datang tanpa baris = belum ada data (null).
     */
    private function periode(?int $tahun, array $tahunTersedia, CarbonImmutable $acuan): array
    {
        $status = fn (int $nilai, int $sekarang) => $nilai < $sekarang ? 'lengkap' : ($nilai === $sekarang ? 'berjalan' : 'akan_datang');
        if ($tahun === null) {
            return array_map(fn ($t) => ['kunci' => $t, 'label' => (string) $t, 'status' => $status($t, $acuan->year)], $tahunTersedia);
        }

        return array_map(fn ($b) => ['kunci' => $b, 'label' => self::BULAN[$b - 1],
            'status' => $status($tahun * 100 + $b, $acuan->year * 100 + $acuan->month)], range(1, 12));
    }

    /**
     * Rincian hanya dibuka bila setiap wilayah induk pada jalur tampil sendiri di tingkatnya. Wilayah yang digabung tidak boleh
     * dibuka lewat URL: total anak-anaknya akan mengungkap nilai wilayah kecil lain dalam baris gabungan.
     */
    private function wilayahAman(AnalitikDw $dw, string $level, ?string $induk, array $jalur): array
    {
        for ($i = 1; $i < count($jalur); $i++) {
            $tingkatAnggota = array_search($jalur[$i][1], self::TURUNAN, true);
            $tampil = array_column($dw->wilayah($tingkatAnggota, $jalur[$i - 1][2])['baris'], 'kode');
            if (! in_array($jalur[$i][2], $tampil, true)) {
                return ['baris' => [], 'gabungan' => null, 'ditahan' => true, 'total' => null];
            }
        }

        return $dw->wilayah($level, $induk);
    }

    /** Jalur kembali: daftar [label, level, induk] dari tingkat teratas sampai tingkat yang sedang dilihat. */
    private function jalur(AnalitikDw $dw, string $level, ?string $induk): array
    {
        $jalur = [['Semua wilayah', 'cakupan', null]];
        $rantai = [];
        $lv = $level;
        $kode = $induk;
        while ($lv !== 'cakupan' && $kode !== null) {
            $levelInduk = array_search($lv, self::TURUNAN, true); // tingkat milik $kode
            $rantai[] = [$levelInduk === 'cakupan' ? $kode : ($dw->namaAnggota($levelInduk, $kode) ?? $kode), $lv, $kode];
            $kode = $dw->indukDari($levelInduk, $kode);
            $lv = $levelInduk;
        }

        return array_merge($jalur, array_reverse($rantai));
    }
}
