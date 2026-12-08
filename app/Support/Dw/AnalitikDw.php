<?php

namespace App\Support\Dw;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Query dashboard analitik yang HANYA membaca data warehouse (koneksi `dw`), tidak pernah OLTP.
 * Pelayanan = fact_pelayanan_donor (tanggal jadwal); Unit darah = fact_unit_darah (tanggal pembuatan unit);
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
            SUM(f.dihentikan_praseleksi) as dihentikan, SUM(CASE WHEN f.status_final = 0 THEN 1 ELSE 0 END) as terbuka,
            SUM(f.seleksi_ditunda) as ditunda, SUM(f.seleksi_ditolak) as ditolak, SUM(f.sebab_hb) as sebab_hb,
            SUM(f.sebab_tekanan_darah) as sebab_tekanan_darah, SUM(f.sebab_berat_badan) as sebab_berat_badan, SUM(f.sebab_lain) as sebab_lain')->first();

        return (int) $r->baris === 0 ? null : array_map('intval', (array) $r);
    }

    /**
     * Nasib unit darah menurut tanggal pembuatan unit: didistribusikan, kedaluwarsa, tidak lulus pelulusan, atau belum didistribusikan.
     * Status dinilai pada tanggal acuan ETL. Filter golongan ABO opsional.
     */
    public function unitDarah(?int $tahun, ?string $abo): ?array
    {
        $dasar = fn () => $this->db->table('fact_unit_darah as f')->join('dim_waktu as t', 't.sk_waktu', '=', 'f.sk_waktu')
            ->join('dim_golongan as g', 'g.sk_golongan', '=', 'f.sk_golongan')
            ->when($tahun !== null, fn ($q) => $q->where('t.tahun', $tahun))
            ->when($abo !== null, fn ($q) => $q->where('g.abo', $abo));
        $komponen = $dasar()->join('dim_komponen as k', 'k.sk_komponen', '=', 'f.sk_komponen')
            ->groupBy('k.kode_komponen')->orderBy('k.kode_komponen')
            ->selectRaw('k.kode_komponen as kode, SUM(f.jumlah_unit) as unit, SUM(f.didistribusikan) as didistribusikan,
                SUM(f.kedaluwarsa) as kedaluwarsa, SUM(f.ditolak_pelulusan) as ditolak, SUM(f.tersedia) as tersedia,
                SUM(f.menunggu_pelulusan) as menunggu, AVG(f.hari_sampai_distribusi) as rata_hari')
            ->get()->mapWithKeys(fn ($r) => [$r->kode => [
                'unit' => (int) $r->unit, 'didistribusikan' => (int) $r->didistribusikan, 'kedaluwarsa' => (int) $r->kedaluwarsa,
                'ditolak' => (int) $r->ditolak, 'tersedia' => (int) $r->tersedia, 'menunggu' => (int) $r->menunggu,
                'rata_hari' => $r->rata_hari === null ? null : round((float) $r->rata_hari, 1),
            ]])->all();
        if (! $komponen) {
            return null;
        }
        $k = collect($komponen);

        return [
            'komponen' => $komponen,
            'nama' => $this->db->table('dim_komponen')->pluck('nama_komponen', 'kode_komponen')->all(),
            'golongan' => $dasar()->groupBy('g.label', 'g.urut_label')->orderBy('g.urut_label')->selectRaw('g.label, SUM(f.jumlah_unit) as unit, COUNT(DISTINCT f.kunci_pendonor) as pendonor')
                ->get()->map(fn ($r) => ['label' => $r->label, 'unit' => (int) $r->unit, 'pendonor' => (int) $r->pendonor])->all(),
            'total' => ['unit' => $k->sum('unit'), 'didistribusikan' => $k->sum('didistribusikan'),
                'kedaluwarsa' => $k->sum('kedaluwarsa'), 'tidak_lulus' => $k->sum('ditolak'), 'belum_keluar' => $k->sum('tersedia') + $k->sum('menunggu')],
        ];
    }

    /** Tren: tahun dipilih -> per bulan; tanpa tahun -> per tahun. Periode tanpa baris tidak dikembalikan. */
    public function trenPelayanan(?int $tahun): array
    {
        $kunci = $tahun ? 't.bulan_no' : 't.tahun';

        return $this->f1($tahun)->groupBy($kunci)
            ->selectRaw("$kunci as periode, SUM(f.jumlah_pemesanan) as pendaftaran")
            ->get()->mapWithKeys(fn ($r) => [(int) $r->periode => (int) $r->pendaftaran])->all();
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
     * Roll-up persediaan harian ke bulan (D10): 12 bulan per komponen dalam satu tahun. Nilai bulan = stok pada tanggal
     * TERAKHIR yang berdata di bulan itu (setara ClosingPeriod pada cube), bukan jumlah antarhari. Bulan tanpa data = 0.
     */
    public function persediaanBulanan(int $tahun, ?string $abo): array
    {
        $nol = $this->db->table('dim_komponen')->orderBy('kode_komponen')->pluck('kode_komponen')->mapWithKeys(fn ($k) => [$k => 0])->all();
        $hasil = array_fill_keys(range(1, 12), ['tanggal' => null, 'stok' => $nol]);
        $akhir = $this->db->table('fact_persediaan_harian as f')->join('dim_waktu as t', 't.sk_waktu', '=', 'f.sk_waktu')
            ->where('t.tahun', $tahun)->groupBy('t.bulan_no')->selectRaw('t.bulan_no, MAX(f.sk_waktu) as sk')->pluck('sk');
        if ($akhir->isEmpty()) {
            return $hasil;
        }
        $nilai = $this->db->table('fact_persediaan_harian as f')->join('dim_waktu as t', 't.sk_waktu', '=', 'f.sk_waktu')
            ->join('dim_komponen as k', 'k.sk_komponen', '=', 'f.sk_komponen')->join('dim_golongan as g', 'g.sk_golongan', '=', 'f.sk_golongan')
            ->whereIn('f.sk_waktu', $akhir->all())->when($abo !== null, fn ($q) => $q->where('g.abo', $abo))
            ->groupBy('t.bulan_no', 't.tanggal', 'k.kode_komponen')
            ->selectRaw('t.bulan_no, t.tanggal, k.kode_komponen, SUM(f.stok_efektif) as stok')->get();
        foreach ($nilai as $r) {
            $hasil[(int) $r->bulan_no]['tanggal'] = (string) $r->tanggal;
            $hasil[(int) $r->bulan_no]['stok'][$r->kode_komponen] = (int) $r->stok;
        }

        return $hasil;
    }

    /**
     * Profil pendaftar (D6): kelompok umur 5 tahunan x jenis kelamin dari dim_profil. Umur = umur saat mendaftar, sehingga satu
     * pendonor dapat masuk dua kelompok. Semua kelompok dikembalikan berurutan; kelompok tanpa pendaftaran bernilai 0.
     */
    public function profil(?int $tahun): array
    {
        $isi = $this->f1($tahun)->join('dim_profil as p', 'p.sk_profil', '=', 'f.sk_profil')->groupBy('p.sk_profil')
            ->selectRaw('p.sk_profil, SUM(f.jumlah_pemesanan) as pendaftaran, COUNT(DISTINCT f.kunci_pendonor) as pendonor,
                SUM(f.penyumbangan_berhasil) as berhasil, SUM(f.seleksi_ditunda) as ditunda')->get()->keyBy('sk_profil');
        $hasil = [];
        foreach ($this->db->table('dim_profil')->orderBy('urut_5')->orderBy('jenis_kelamin')->get() as $d) {
            $r = $isi->get($d->sk_profil);
            $hasil[$d->kelompok_5][$d->jenis_kelamin] = [
                'pendaftaran' => (int) ($r->pendaftaran ?? 0), 'pendonor' => (int) ($r->pendonor ?? 0),
                'berhasil' => (int) ($r->berhasil ?? 0), 'ditunda' => (int) ($r->ditunda ?? 0),
            ];
        }

        return $hasil;
    }

    /**
     * D5: banyaknya pendonor menurut berapa kali donor berhasil pada periode (0 = mendaftar tetapi belum pernah berhasil).
     * Kelompok mengikuti contoh dosen (CB 1537); belum ada sumber untuk batas "loyal", jadi istilah itu tidak dipakai.
     */
    public function frekuensiDonor(?int $tahun): array
    {
        $kali = $this->f1($tahun)->groupBy('f.kunci_pendonor')->selectRaw('SUM(f.penyumbangan_berhasil) as kali')->pluck('kali')->map(fn ($k) => (int) $k);
        $distribusi = $kali->isEmpty() ? [] : array_replace(array_fill(0, $kali->max() + 1, 0), $kali->countBy()->all());
        $antara = fn ($a, $b) => $kali->filter(fn ($k) => $k >= $a && $k <= $b)->count();

        return ['distribusi' => $distribusi, 'kelompok' => ['Belum pernah donor berhasil' => $antara(0, 0), '1-5 kali' => $antara(1, 5),
            '6-10 kali' => $antara(6, 10), 'Lebih dari 10 kali' => $kali->filter(fn ($k) => $k > 10)->count()]];
    }

    /**
     * D11: roll-up F3 harian ke tahunan. Per komponen x golongan: berapa hari persediaannya rendah (flag_rendah, stok <= jumlah minimum,
     * aturan yang sama dengan halaman PETUGAS) dari hari yang ada datanya. Pasangan tanpa jumlah minimum dipisah, tidak dianggap rendah.
     */
    public function seringRendah(int $tahun, ?string $abo): array
    {
        $r = $this->db->table('fact_persediaan_harian as f')->join('dim_waktu as t', 't.sk_waktu', '=', 'f.sk_waktu')
            ->join('dim_komponen as k', 'k.sk_komponen', '=', 'f.sk_komponen')->join('dim_golongan as g', 'g.sk_golongan', '=', 'f.sk_golongan')
            ->where('t.tahun', $tahun)->when($abo !== null, fn ($q) => $q->where('g.abo', $abo))
            ->groupBy('k.kode_komponen', 'g.label', 'g.urut_label')
            ->selectRaw('k.kode_komponen, g.label, SUM(f.flag_rendah) as rendah, COUNT(*) as hari, MIN(f.jumlah_minimum) as mn, MAX(f.jumlah_minimum) as mx')
            ->orderBy('k.kode_komponen')->orderBy('g.urut_label')->get();
        $ada = $r->whereNotNull('mx');

        return [
            'tahun' => $tahun,
            'baris' => $ada->map(fn ($x) => ['komponen' => $x->kode_komponen, 'golongan' => $x->label, 'rendah' => (int) $x->rendah, 'hari' => (int) $x->hari])
                ->sortBy([['rendah', 'desc'], [fn ($a, $b) => $b['rendah'] / $b['hari'] <=> $a['rendah'] / $a['hari']]])->values()->all(),
            'tanpa_ambang' => $r->whereNull('mx')->map(fn ($x) => $x->kode_komponen.' '.$x->label)->values()->all(),
            'minimum_terkecil' => $ada->isEmpty() ? null : (int) $ada->min('mn'),
            'minimum_terbesar' => $ada->isEmpty() ? null : (int) $ada->max('mx'),
        ];
    }

    private function f1(?int $tahun)
    {
        return $this->db->table('fact_pelayanan_donor as f')->join('dim_waktu as t', 't.sk_waktu', '=', 'f.sk_waktu')
            ->when($tahun !== null, fn ($q) => $q->where('t.tahun', $tahun));
    }
}
