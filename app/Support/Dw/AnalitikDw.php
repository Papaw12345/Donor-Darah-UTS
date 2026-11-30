<?php

namespace App\Support\Dw;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Query dashboard analitik yang HANYA membaca data warehouse (koneksi `dw`), tidak pernah OLTP.
 * Pelayanan = fact_pelayanan_donor (tanggal jadwal); Penyumbangan = fact_penyumbangan (tanggal pengambilan);
 * Persediaan = fact_persediaan_harian (tanggal persediaan, semi-aditif: tidak pernah dijumlah antarhari).
 */
class AnalitikDw
{
    /** Kelompok wilayah dengan pendonor berbeda di bawah ambang ini tidak ditampilkan sendiri (privasi). */
    public const AMBANG_PRIVASI = 5;

    public const LEVEL_WILAYAH = ['cakupan', 'kota', 'kecamatan', 'kelurahan'];

    private const KOLOM_WILAYAH = [
        'cakupan' => ['w.cakupan_analitik', 'w.cakupan_analitik', null],
        'kota' => ['w.kode_kabkota', 'w.kabkota', 'w.cakupan_analitik'],
        'kecamatan' => ['w.kode_kecamatan', 'w.kecamatan', 'w.kode_kabkota'],
        'kelurahan' => ['w.kode_kelurahan', 'w.kelurahan', 'w.kode_kecamatan'],
    ];

    private ConnectionInterface $db;

    public function __construct(?ConnectionInterface $db = null)
    {
        $this->db = $db ?? DB::connection('dw');
    }

    /** Run ETL terakhir yang SUKSES (tabel kontrol etl_run). */
    public function etlTerakhir(): ?object
    {
        return $this->db->table('etl_run')->where('status', 'SUKSES')->orderByDesc('id')->first();
    }

    public function tahunTersedia(): array
    {
        return $this->db->table('fact_pelayanan_donor as f')->join('dim_waktu as t', 't.sk_waktu', '=', 'f.sk_waktu')
            ->distinct()->orderBy('t.tahun')->pluck('t.tahun')->map(fn ($v) => (int) $v)->all();
    }

    /** Tahapan pelayanan (tanggal jadwal). Semua ukuran = jumlah pendaftaran, kecuali pendonor_unik (orang berbeda). */
    public function pelayanan(?int $tahun): ?array
    {
        $r = $this->f1($tahun)->selectRaw('COUNT(*) as baris, SUM(f.jumlah_pemesanan) as pendaftaran, COUNT(DISTINCT f.kunci_pendonor) as pendonor_unik,
            SUM(f.checkin) as hadir, SUM(f.diseleksi) as diseleksi, SUM(f.seleksi_layak) as layak, SUM(f.penyumbangan_berhasil) as berhasil,
            SUM(f.penyumbangan_gagal) as gagal, SUM(f.dibatalkan) as dibatalkan, SUM(f.tidak_hadir) as tidak_hadir,
            SUM(f.dihentikan_praseleksi) as dihentikan, SUM(CASE WHEN f.status_final = 0 THEN 1 ELSE 0 END) as terbuka')->first();

        return (int) $r->baris === 0 ? null : array_map('intval', (array) $r);
    }

    /** Penyumbangan (tanggal pengambilan); filter golongan ABO opsional. */
    public function penyumbangan(?int $tahun, ?string $abo): ?array
    {
        $r = $this->f4($tahun, $abo)->selectRaw('COUNT(*) as baris, SUM(f.berhasil) as berhasil, SUM(f.gagal) as gagal,
            COUNT(DISTINCT f.kunci_pendonor_berhasil) as pendonor_unik_berhasil, SUM(f.volume_ml_berhasil) as volume')->first();

        return (int) $r->baris === 0 ? null : array_map('intval', (array) $r);
    }

    /** Tren: tahun dipilih -> per bulan; tanpa tahun -> per tahun. Periode tanpa baris tidak dikembalikan. */
    public function trenPelayanan(?int $tahun): array
    {
        $kunci = $tahun ? 't.bulan_no' : 't.tahun';

        return $this->f1($tahun)->groupBy($kunci)
            ->selectRaw("$kunci as periode, SUM(f.jumlah_pemesanan) as pendaftaran, SUM(f.checkin) as hadir")
            ->get()->mapWithKeys(fn ($r) => [(int) $r->periode => ['pendaftaran' => (int) $r->pendaftaran, 'hadir' => (int) $r->hadir]])->all();
    }

    public function trenPenyumbangan(?int $tahun, ?string $abo): array
    {
        $kunci = $tahun ? 't.bulan_no' : 't.tahun';

        return $this->f4($tahun, $abo)->groupBy($kunci)->selectRaw("$kunci as periode, SUM(f.berhasil) as berhasil")
            ->get()->mapWithKeys(fn ($r) => [(int) $r->periode => (int) $r->berhasil])->all();
    }

    /** Donor berhasil per golongan darah. */
    public function distribusiGolongan(?int $tahun, ?string $abo): array
    {
        return $this->f4($tahun, $abo)->groupBy('g.label', 'g.urut_label')->orderBy('g.urut_label')
            ->selectRaw('g.label, SUM(f.berhasil) as berhasil, SUM(f.volume_ml_berhasil) as volume, COUNT(DISTINCT f.kunci_pendonor_berhasil) as pendonor_unik')
            ->get()->map(fn ($r) => ['label' => $r->label, 'berhasil' => (int) $r->berhasil, 'volume' => (int) $r->volume,
                'pendonor_unik' => (int) $r->pendonor_unik])->all();
    }

    /**
     * Sebaran pendaftaran menurut domisili saat mendaftar, SELURUH periode (filter tahun sengaja tidak dipakai agar tidak ada
     * inferensi selisih antarperiode; data ini juga tidak punya dimensi golongan). Perlindungan sel kecil:
     *  1. wilayah dengan pendonor berbeda < AMBANG_PRIVASI digabung ke satu baris "wilayah lain";
     *  2. baris gabungan harus berisi >= AMBANG_PRIVASI pendonor berbeda (otomatis >= 2 wilayah); bila belum, wilayah terkecil ikut digabung;
     *  3. bila tidak ada wilayah yang tetap dapat ditampilkan sendiri, rincian ditahan seluruhnya.
     * Total induk dikurangi baris yang tampil hanya mengungkap agregat gabungan yang sudah memenuhi ambang.
     * $rincianLengkap = true (hanya untuk data sintetis, diputuskan controller dari konfigurasi server): semua wilayah tampil sendiri.
     */
    public function wilayah(string $level, ?string $induk, bool $rincianLengkap = false): array
    {
        [$kolomKode, $kolomNama, $kolomInduk] = self::KOLOM_WILAYAH[$level];
        $dasar = fn () => $this->db->table('fact_pelayanan_donor as f')->join('dim_wilayah as w', 'w.sk_wilayah', '=', 'f.sk_wilayah')
            ->when($kolomInduk !== null, fn ($q) => $q->where($kolomInduk, $induk));
        $baris = $dasar()->groupBy($kolomKode, $kolomNama)->orderByRaw('MIN(w.urut_cakupan)')->orderBy($kolomNama)
            ->selectRaw("$kolomKode as kode, $kolomNama as nama, SUM(f.jumlah_pemesanan) as pendaftaran,
                         COUNT(DISTINCT f.kunci_pendonor) as pendonor_unik, SUM(f.penyumbangan_berhasil) as berhasil")
            ->get()->map(fn ($r) => ['kode' => $r->kode, 'nama' => $r->nama, 'pendaftaran' => (int) $r->pendaftaran,
                'pendonor_unik' => (int) $r->pendonor_unik, 'berhasil' => (int) $r->berhasil])->values();

        if ($rincianLengkap) {
            return ['baris' => $baris->all(), 'gabungan' => null, 'ditahan' => false,
                'total' => ['pendaftaran' => $baris->sum('pendaftaran'), 'berhasil' => $baris->sum('berhasil')]];
        }

        $gabung = $baris->filter(fn ($r) => $r['pendonor_unik'] < self::AMBANG_PRIVASI)->pluck('kode')->all();
        $unikGabung = fn (array $kode) => (int) $dasar()->whereIn($kolomKode, $kode)->selectRaw('COUNT(DISTINCT f.kunci_pendonor) as n')->first()->n;
        while ($gabung && count($gabung) < $baris->count() && $unikGabung($gabung) < self::AMBANG_PRIVASI) {
            $gabung[] = $baris->whereNotIn('kode', $gabung)->sortBy('pendonor_unik')->first()['kode'];
        }
        $tampil = $baris->whereNotIn('kode', $gabung)->values()->all();
        $anggota = $baris->whereIn('kode', $gabung);

        return [
            'baris' => $tampil,
            'gabungan' => $gabung && $tampil ? ['jumlah_wilayah' => $anggota->count(), 'pendaftaran' => $anggota->sum('pendaftaran'),
                'pendonor_unik' => $unikGabung($gabung), 'berhasil' => $anggota->sum('berhasil')] : null,
            'ditahan' => $baris->isNotEmpty() && ! $tampil,
            'total' => ['pendaftaran' => $baris->sum('pendaftaran'), 'berhasil' => $baris->sum('berhasil')],
        ];
    }

    /** Nama kab/kota yang menjadi cakupan KOTA_FOKUS (dibaca dari dimensi, tidak ditulis tetap di kode). */
    public function namaKotaFokus(): ?string
    {
        return $this->db->table('dim_wilayah')->where('cakupan_analitik', 'KOTA_FOKUS')->value('kabkota');
    }

    public function namaAnggota(string $level, string $kode): ?string
    {
        [$kolomKode, $kolomNama] = self::KOLOM_WILAYAH[$level];

        return $this->db->table('dim_wilayah as w')->where($kolomKode, $kode)->value($kolomNama);
    }

    /** Kode induk satu anggota (untuk jalur kembali). */
    public function indukDari(string $level, string $kode): ?string
    {
        [$kolomKode, , $kolomInduk] = self::KOLOM_WILAYAH[$level];

        return $kolomInduk ? $this->db->table('dim_wilayah as w')->where($kolomKode, $kode)->value($kolomInduk) : null;
    }

    /** Rentang tanggal yang benar-benar memiliki baris persediaan. */
    public function rentangPersediaan(): array
    {
        $r = $this->db->table('fact_persediaan_harian')->selectRaw('MIN(sk_waktu) as awal, MAX(sk_waktu) as akhir')->first();
        $tgl = fn ($sk) => $sk ? $this->db->table('dim_waktu')->where('sk_waktu', $sk)->value('tanggal') : null;

        return ['awal' => $tgl($r->awal), 'akhir' => $tgl($r->akhir)];
    }

    /**
     * Persediaan pada satu tanggal: matriks komponen x golongan. rendah = stok <= ambang minimum; ambang NULL = belum diatur
     * (tidak dianggap rendah). Tanggal tanpa baris -> [] (tidak diganti nol).
     */
    public function persediaan(string $tanggal, ?string $abo): array
    {
        $rows = $this->db->table('fact_persediaan_harian as f')->join('dim_waktu as t', 't.sk_waktu', '=', 'f.sk_waktu')
            ->join('dim_komponen as k', 'k.sk_komponen', '=', 'f.sk_komponen')->join('dim_golongan as g', 'g.sk_golongan', '=', 'f.sk_golongan')
            ->where('t.tanggal', $tanggal)->when($abo !== null, fn ($q) => $q->where('g.abo', $abo))
            ->orderBy('k.kode_komponen')->orderBy('g.urut_label')
            ->select('k.kode_komponen', 'k.nama_komponen', 'g.label', 'f.stok_efektif', 'f.jumlah_minimum', 'f.flag_rendah', 'f.jenis_baris')->get();
        if ($rows->isEmpty()) {
            return [];
        }

        return [
            'golongan' => $rows->pluck('label')->unique()->values()->all(),
            'komponen' => $rows->groupBy('kode_komponen')->map(fn ($g) => [
                'nama' => $g->first()->nama_komponen,
                'sel' => $g->mapWithKeys(fn ($r) => [$r->label => ['stok' => (int) $r->stok_efektif,
                    'minimum' => $r->jumlah_minimum === null ? null : (int) $r->jumlah_minimum,
                    'rendah' => $r->flag_rendah === null ? null : (bool) $r->flag_rendah]])->all(),
                'total' => (int) $g->sum('stok_efektif'),
                'rendah' => $g->filter(fn ($r) => (int) $r->flag_rendah === 1)->count(),
                'tanpa_ambang' => $g->whereNull('flag_rendah')->count(),
            ])->all(),
            'dasar' => $rows->pluck('jenis_baris')->unique()->values()->all(),
        ];
    }

    /**
     * Persediaan akhir bulan per komponen dalam satu tahun: nilai pada tanggal TERAKHIR yang berdata di setiap bulan
     * (setara ClosingPeriod pada cube), bukan jumlah antarhari.
     */
    public function persediaanAkhirBulan(int $tahun, ?string $abo): array
    {
        $akhir = $this->db->table('fact_persediaan_harian as f')->join('dim_waktu as t', 't.sk_waktu', '=', 'f.sk_waktu')
            ->where('t.tahun', $tahun)->groupBy('t.bulan_no')->selectRaw('t.bulan_no, MAX(f.sk_waktu) as sk')->pluck('sk');
        if ($akhir->isEmpty()) {
            return [];
        }
        $nilai = $this->db->table('fact_persediaan_harian as f')->join('dim_waktu as t', 't.sk_waktu', '=', 'f.sk_waktu')
            ->join('dim_komponen as k', 'k.sk_komponen', '=', 'f.sk_komponen')->join('dim_golongan as g', 'g.sk_golongan', '=', 'f.sk_golongan')
            ->whereIn('f.sk_waktu', $akhir->all())->when($abo !== null, fn ($q) => $q->where('g.abo', $abo))
            ->groupBy('t.bulan_no', 't.tanggal', 'k.kode_komponen')
            ->selectRaw('t.bulan_no, t.tanggal, k.kode_komponen, SUM(f.stok_efektif) as stok')->get();

        return $nilai->groupBy(fn ($r) => (int) $r->bulan_no)->sortKeys()->map(fn ($g) => [
            'tanggal' => (string) $g->first()->tanggal,
            // bulan berjalan / data berhenti di tengah bulan: tanggal terakhir berdata BUKAN akhir bulan kalender
            'akhir_bulan_kalender' => \Carbon\CarbonImmutable::parse($g->first()->tanggal)->isLastOfMonth(),
            'stok' => $g->mapWithKeys(fn ($r) => [$r->kode_komponen => (int) $r->stok])->all(),
        ])->all();
    }

    private function f1(?int $tahun)
    {
        return $this->db->table('fact_pelayanan_donor as f')->join('dim_waktu as t', 't.sk_waktu', '=', 'f.sk_waktu')
            ->when($tahun !== null, fn ($q) => $q->where('t.tahun', $tahun));
    }

    private function f4(?int $tahun, ?string $abo)
    {
        return $this->db->table('fact_penyumbangan as f')->join('dim_waktu as t', 't.sk_waktu', '=', 'f.sk_waktu')
            ->join('dim_golongan as g', 'g.sk_golongan', '=', 'f.sk_golongan')
            ->when($tahun !== null, fn ($q) => $q->where('t.tahun', $tahun))
            ->when($abo !== null, fn ($q) => $q->where('g.abo', $abo));
    }
}
