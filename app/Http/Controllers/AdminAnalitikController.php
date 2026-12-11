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
            'per' => ['nullable', Rule::in(['bulan', 'kuartal', 'tahun'])],
        ]);
        $tahun = isset($v['tahun']) ? (int) $v['tahun'] : null;
        $abo = $v['abo'] ?? null;
        // Semua tahun hanya boleh per tahun; satu tahun dipilih -> per bulan (awal) atau per kuartal
        $per = $tahun === null ? 'tahun' : (in_array($v['per'] ?? null, ['bulan', 'kuartal'], true) ? $v['per'] : 'bulan');
        $induk = $v['induk'] ?? null;
        $level = ($v['level'] ?? 'cakupan') !== 'cakupan' && $induk !== null ? $v['level'] : 'cakupan';
        $filter = ['tahun' => $tahun, 'per' => $per, 'abo' => $abo, 'level' => $level, 'induk' => $level === 'cakupan' ? null : $induk];

        try {
            $dw = new AnalitikDw;
            $etl = $dw->etlTerakhir();
            // acuan "bulan berjalan / mendatang" = waktu data terakhir diperbarui, bukan jam server
            $acuan = $etl ? CarbonImmutable::parse($etl->selesai) : CarbonImmutable::now('Asia/Jakarta');
            $periode = $this->periode($tahun, $per, $dw->tahunTersedia(), $acuan);
            $rentang = $dw->rentangPersediaan();
            $tanggal = $v['tanggal'] ?? $rentang['akhir'];
            $trenF1 = $dw->trenPelayanan($tahun, $per);
            $dataSintetis = $etl && str_contains((string) $etl->catatan, 'SINTETIS');
            // rincian wilayah tanpa penggabungan: konfigurasi server + data warehouse sintetis + bukan production (tidak lewat URL)
            $rincianLengkap = config('udd.analitik_rincian_lengkap') === true && ! app()->isProduction() && $dataSintetis;
            // domisili dimulai dari semua kab/kota (Kota Surabaya di urutan pertama), lalu kecamatan, lalu kelurahan
            if (! in_array($level, ['kecamatan', 'kelurahan'], true) || $induk === null) {
                $level = 'kota';
                $induk = null;
            }
            $filter['level'] = $level;
            $filter['induk'] = $induk;
            $jalur = $this->jalur($dw, $level, $induk);

            return view('admin.analitik', [
                'tersedia' => true,
                'filter' => $filter,
                'etl' => $etl,
                'dataSintetis' => $dataSintetis,
                'rincianLengkap' => $rincianLengkap,
                'tahunTersedia' => $dw->tahunTersedia(),
                'pelayanan' => $dw->pelayanan($tahun),
                'profil' => $dw->profil($tahun),
                'frekuensiDonor' => $dw->frekuensiDonor($tahun),
                'unitDarah' => $dw->unitDarah($tahun, $abo),
                'trenPelayanan' => array_map(fn ($p) => $p + [
                    'pendonor' => $p['status'] === 'akan_datang' ? null : ($trenF1[$p['kunci']] ?? 0),
                ], $periode),
                'wilayah' => $rincianLengkap
                    ? $dw->wilayah($level, $induk, true, $tahun)
                    : $this->wilayahAman($dw, $level, $induk, $jalur, $tahun),
                'jalurWilayah' => $jalur,
                'kotaFokus' => $dw->namaKotaFokus(),
                'levelTurunan' => self::TURUNAN[$level] ?? null,
                'rentangPersediaan' => $rentang,
                'tanggalPersediaan' => $tanggal,
                'persediaan' => $tanggal ? $dw->persediaan($tanggal, null) : [],
                'ambangPrivasi' => AnalitikDw::AMBANG_PRIVASI,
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
    private function periode(?int $tahun, string $per, array $tahunTersedia, CarbonImmutable $acuan): array
    {
        $status = fn (int $nilai, int $sekarang) => $nilai < $sekarang ? 'lengkap' : ($nilai === $sekarang ? 'berjalan' : 'akan_datang');
        if ($per === 'tahun') {
            return array_map(fn ($t) => ['kunci' => $t, 'label' => (string) $t, 'status' => $status($t, $acuan->year)], $tahunTersedia);
        }
        if ($per === 'kuartal') {
            return array_map(fn ($q) => ['kunci' => $q, 'label' => 'Q'.$q.' '.$tahun,
                'status' => $status($tahun * 10 + $q, $acuan->year * 10 + intdiv($acuan->month + 2, 3))], [1, 2, 3, 4]);
        }

        return array_map(fn ($b) => ['kunci' => $b, 'label' => self::BULAN[$b - 1],
            'status' => $status($tahun * 100 + $b, $acuan->year * 100 + $acuan->month)], range(1, 12));
    }

    /**
     * Rincian hanya dibuka bila setiap wilayah induk pada jalur tampil sendiri di tingkatnya. Wilayah yang digabung tidak boleh
     * dibuka lewat URL: total anak-anaknya akan mengungkap nilai wilayah kecil lain dalam baris gabungan.
     */
    private function wilayahAman(AnalitikDw $dw, string $level, ?string $induk, array $jalur, ?int $tahun): array
    {
        for ($i = 1; $i < count($jalur); $i++) {
            $tingkatAnggota = array_search($jalur[$i][1], self::TURUNAN, true);
            $tampil = array_column($dw->wilayah($tingkatAnggota, $jalur[$i - 1][2], false, $tahun)['baris'], 'kode');
            if (! in_array($jalur[$i][2], $tampil, true)) {
                return ['baris' => [], 'gabungan' => null, 'ditahan' => true, 'total' => null];
            }
        }

        return $dw->wilayah($level, $induk, false, $tahun);
    }

    /** Jalur kembali: daftar [label, level, induk], mulai dari semua kab/kota sampai tingkat yang sedang dilihat. */
    private function jalur(AnalitikDw $dw, string $level, ?string $induk): array
    {
        $rantai = [];
        $lv = $level;
        $kode = $induk;
        while ($lv !== 'kota' && $kode !== null) {
            $levelInduk = array_search($lv, self::TURUNAN, true); // tingkat milik $kode
            $rantai[] = [$dw->namaAnggota($levelInduk, $kode) ?? $kode, $lv, $kode];
            $kode = $dw->indukDari($levelInduk, $kode);
            $lv = $levelInduk;
        }

        return array_merge([['Semua kabupaten/kota', 'kota', null]], array_reverse($rantai));
    }
}
