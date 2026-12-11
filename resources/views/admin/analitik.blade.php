@extends('layouts.app')

@section('title', 'Analisis Donor | Donor Darah UDD')

@php
    $nf = fn ($n) => $n === null ? 'Belum ada data' : number_format($n, 0, ',', '.');
    $persen = fn ($n, $d) => $d > 0 ? number_format($n / $d * 100, 1, ',', '.').'%' : '-';
    $q = fn (array $ubah, string $bagian = '') => route('admin.analitik', array_filter(array_merge($filter, ['tanggal' => request('tanggal')], $ubah), fn ($x) => $x !== null && $x !== '')).$bagian;
    $tgl = fn ($t) => \Carbon\Carbon::parse($t)->locale('id')->translatedFormat('j F Y');
    $lingkupTahun = $filter['tahun'] ? 'Tahun '.$filter['tahun'] : 'Semua periode';
    $kota = $kotaFokus ?? 'Kota Surabaya';
@endphp

@section('content')
<div class="container page-shell viz-root">
    <header class="kepala-analisis">
        <div>
            <h1 class="page-title">Analisis Donor</h1>
            @if ($tersedia ?? false)
                <p class="analisis-meta">{{ $dataSintetis ? 'Data sintetis, diperbarui' : 'Diperbarui' }} {{ $etl ? \Carbon\Carbon::parse($etl->selesai)->locale('id')->translatedFormat('j F Y, H.i').' WIB' : 'belum pernah' }}</p>
            @endif
        </div>
    </header>

    @include('partials.alerts')

    @if (! $tersedia)
        <div class="alert alert-error" role="alert">
            <strong>Data analisis sedang tidak dapat dibaca.</strong>
            Halaman pelayanan lain (jadwal, check-in, seleksi, pengambilan darah, dan persediaan) tetap dapat digunakan seperti biasa.
            Coba buka kembali halaman ini setelah layanan data analisis aktif.
        </div>
    @else
        <nav class="lompat-bagian" aria-label="Bagian halaman">
            <a href="#persediaan">Persediaan harian</a>
            <a href="#unit-darah">Stok unit darah</a>
            <a href="#pelayanan">Pelayanan donor</a>
            <a href="#domisili">Domisili</a>
        </nav>

        {{-- Kelompok 4: persediaan (fakta persediaan harian, tidak dijumlah antarhari) --}}
        @php $rekonstruksi = in_array('REKONSTRUKSI_MODEL', $persediaan['dasar'] ?? [], true); @endphp
        @php $tanpaAmbangTeks = $dataSintetis ? "Tidak pernah didistribusikan, kebutuhannya tidak bisa dihitung" : "Jumlah minimum belum ditetapkan"; @endphp
        <section class="bagian-analisis" aria-labelledby="persediaan">
            <div class="judul-bagian judul-dengan-filter">
                <h2 class="section-title" id="persediaan">Persediaan Darah Harian</h2>
                <form class="filter-judul" method="GET" action="{{ route('admin.analitik') }}#persediaan" aria-label="Pilih tanggal persediaan">
                    @foreach (array_filter(\Illuminate\Support\Arr::except($filter, ['tanggal'])) as $k => $val)<input type="hidden" name="{{ $k }}" value="{{ $val }}">@endforeach
                    <label for="tanggal">Tanggal</label>
                    <input id="tanggal" type="date" name="tanggal" value="{{ $tanggalPersediaan }}" min="{{ $rentangPersediaan['awal'] }}" max="{{ $rentangPersediaan['akhir'] }}" onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()">
                    <noscript><button class="button button-secondary" type="submit">Lihat</button></noscript>
                </form>
            </div>
            @if (! $rentangPersediaan['akhir'])
                <div class="empty-state">Belum ada data persediaan.</div>
            @elseif (! $persediaan)
                <div class="empty-state">Data persediaan untuk tanggal ini tidak tersedia. Pilih tanggal dalam rentang data di atas.</div>
            @else
                @php
                    $pasangan = collect($persediaan['komponen'])->flatMap(fn ($k) => array_values($k['sel']));   // array_values: kunci golongan sama di tiap komponen tidak boleh saling timpa
                    $semuaJenis = $pasangan->count();   // komponen x golongan; yang belum punya batas minimum tidak mungkin tercatat rendah
                    $rendahN = $pasangan->filter(fn ($c) => $c['rendah'] === true)->count();
                    $tersedikit = collect($persediaan['komponen'])->sortBy('total')->keys()->first();
                @endphp
                <dl class="dashboard-summary admin-summary">
                    <div class="dashboard-summary-item"><dt class="summary-label">Stok tersedia</dt><dd class="summary-value">{{ $nf(collect($persediaan['komponen'])->sum('total')) }} <span class="summary-satuan">unit</span></dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Stok rendah</dt><dd class="summary-value {{ $rendahN > 0 ? 'nilai-rendah' : 'nilai-aman' }}">{{ $rendahN }} dari {{ $semuaJenis }}</dd><dd class="summary-sub">Kombinasi komponen dan golongan darah</dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Komponen paling sedikit</dt><dd class="summary-value {{ $persediaan['komponen'][$tersedikit]['rendah'] > 0 ? 'nilai-rendah' : 'nilai-aman' }}">{{ $tersedikit }} &middot; {{ $nf($persediaan['komponen'][$tersedikit]['total']) }} <span class="summary-satuan">unit</span></dd></div>
                </dl>

                <article class="panel">
                    <h3>Persediaan unit per komponen dan golongan darah</h3>
                    <div class="table-container"><table class="data-table table-compact tabel-persediaan peta-stok">
                        <thead><tr><th scope="col">Komponen</th>@foreach ($persediaan['golongan'] as $g)<th scope="col" class="angka">{{ $g }}</th>@endforeach<th scope="col" class="angka">Jumlah</th></tr></thead>
                        <tbody>
                        @foreach ($persediaan['komponen'] as $kode => $k)
                            <tr>
                                <th scope="row"><abbr title="{{ $k['nama'] }}">{{ $kode }}</abbr></th>
                                @foreach ($persediaan['golongan'] as $g)
                                    @php
                                        $sel = $k['sel'][$g] ?? null;
                                        $kelas = ! $sel ? 'sel-kosong' : ($sel['rendah'] === null ? 'sel-tanpa-batas' : ($sel['rendah'] ? 'sel-rendah' : 'sel-aman'));
                                        $judulSel = ! $sel ? '' : ($sel['rendah'] === null ? 'Belum ada batas minimum' : ($sel['rendah'] ? 'Rendah, batas minimum '.$sel['minimum'] : 'Aman, batas minimum '.$sel['minimum']));
                                    @endphp
                                    <td class="angka {{ $kelas }}" @if ($judulSel) title="{{ $judulSel }}" @endif>{{ $sel ? $sel['stok'] : '-' }}</td>
                                @endforeach
                                <td class="angka"><strong>{{ $nf($k['total']) }}</strong></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                    <div class="legenda-peta" aria-label="Arti warna">
                        <span><i class="kotak sel-rendah"></i>Rendah</span>
                        <span><i class="kotak sel-aman"></i>Aman</span>
                    </div>
                </article>
            @endif
        </section>

        {{-- Periode analisis: satu bar untuk bagian Stok Unit Darah dan Pelayanan Donor (tidak untuk persediaan harian, yang memakai tanggal) --}}
        <section class="bagian-analisis periode-analisis" aria-labelledby="periode-analisis">
            <form class="filter-periode" method="GET" action="{{ route('admin.analitik') }}" aria-label="Periode analisis">
                <h2 class="judul-periode" id="periode-analisis">Periode Analisis</h2>
                <div class="periode-isi">
                @foreach (array_filter(\Illuminate\Support\Arr::except($filter, ['tahun'])) as $k => $val)<input type="hidden" name="{{ $k }}" value="{{ $val }}">@endforeach
                @if (request('tanggal'))<input type="hidden" name="tanggal" value="{{ request('tanggal') }}">@endif
                <div class="form-field">
                    <select id="tahun" name="tahun" aria-label="Periode analisis" onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()">
                        <option value="">Semua tahun</option>
                        @foreach ($tahunTersedia as $t)
                            <option value="{{ $t }}" @selected($filter['tahun'] === $t)>{{ $t }}</option>
                        @endforeach
                    </select>
                </div>
                <noscript><button class="button button-primary" type="submit">Tampilkan</button></noscript>
                </div>
            </form>
        </section>

        {{-- Kelompok 3: pemakaian unit darah (fakta unit darah, tanggal pembuatan unit) --}}
        <section class="bagian-analisis" aria-labelledby="unit-darah">
            <div class="judul-bagian judul-dengan-filter">
                <h2 class="section-title" id="unit-darah">Stok Unit Darah</h2>
            <form class="filter-judul" method="GET" action="{{ route('admin.analitik') }}#unit-darah" aria-label="Filter golongan darah">
                @foreach (array_filter(\Illuminate\Support\Arr::except($filter, ['abo'])) as $k => $val)<input type="hidden" name="{{ $k }}" value="{{ $val }}">@endforeach
                @if (request('tanggal'))<input type="hidden" name="tanggal" value="{{ request('tanggal') }}">@endif
                <label for="abo">Golongan darah</label>
                    <select id="abo" name="abo" onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()">
                        <option value="">Semua golongan</option>
                        @foreach (['A', 'B', 'AB', 'O'] as $g)
                            <option value="{{ $g }}" @selected($filter['abo'] === $g)>{{ $g }}</option>
                        @endforeach
                    </select>
                <noscript><button class="button button-secondary" type="submit">Lihat</button></noscript>
            </form>
            </div>
            @if (! $unitDarah)
                <div class="empty-state">Belum ada data unit darah untuk pilihan ini.</div>
            @else
                @php
                    $tu = $unitDarah['total'];
                    $statusUnit = [
                        ['didistribusikan', '#4b9478', 'Terdistribusi'], ['kedaluwarsa', '#d6a044', 'Kedaluwarsa'],
                        ['ditolak', '#c65a62', 'Tidak lulus uji lab'], ['belum', '#8494a3', 'Belum terdistribusi'],
                    ];
                @endphp
                <dl class="dashboard-summary admin-summary ringkasan-lima">
                    <div class="dashboard-summary-item"><dt class="summary-label">Total unit darah dibuat</dt><dd class="summary-value">{{ $nf($tu['unit']) }} <span class="summary-satuan">unit</span></dd></div>
                    @foreach ([['Terdistribusi', $tu['didistribusikan'], '#4b9478'], ['Kedaluwarsa', $tu['kedaluwarsa'], '#d6a044'], ['Tidak lulus uji lab', $tu['tidak_lulus'], '#c65a62'], ['Belum terdistribusi', $tu['belum_keluar'], '#8494a3']] as [$judul, $n, $warna])
                        <div class="dashboard-summary-item"><dt class="summary-label">{{ $judul }}</dt><dd class="summary-value" style="color: {{ $warna }}">{{ $nf($n) }} <span class="summary-satuan">unit</span></dd><dd class="summary-sub">{{ $persen($n, $tu['unit']) }} dari total unit</dd></div>
                    @endforeach
                </dl>

                <div class="panel-grid">
                    <article class="panel panel-isi">
                        <h3>Status unit per komponen</h3>
                        <div class="viz-legend viz-legend-satu-baris">@foreach ($statusUnit as [, $warna, $nama])<span style="--c:{{ $warna }}">{{ $nama }}</span>@endforeach</div>
                        <div class="grafik-batang grafik-tumpuk" role="group" aria-label="Grafik batang bertumpuk status unit per komponen. Arahkan kursor ke warna untuk melihat jumlah unit">
                            @foreach ($unitDarah['komponen'] as $kode => $k)
                                @php $k['belum'] = $k['tersedia'] + $k['menunggu']; @endphp
                                <div class="batang-baris">
                                    <span class="batang-label"><abbr title="{{ $unitDarah['nama'][$kode] ?? $kode }}">{{ $kode }}</abbr></span>
                                    <span class="batang-trek">
                                        <span class="tumpuk">
                                            @foreach ($statusUnit as [$kunci, $warna, $nama])
                                                @if ($k[$kunci] > 0)
                                                    <span class="segmen" tabindex="0" style="flex-grow: {{ $k[$kunci] }}; --c: {{ $warna }}" aria-label="{{ $kode }} {{ $nama }}: {{ $nf($k[$kunci]) }} unit">
                                                        <span class="tip" role="tooltip"><strong>{{ $kode }} &middot; {{ $nama }}</strong>{{ $nf($k[$kunci]) }} unit ({{ $persen($k[$kunci], $k['unit']) }})</span>
                                                    </span>
                                                @endif
                                            @endforeach
                                        </span>
                                        <span class="batang-nilai">{{ $nf($k['unit']) }} unit</span>
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </article>

                    @if ($unitDarah['golongan'])
                        @php
                            $perGol = collect($unitDarah['golongan'])->keyBy('label');
                            $golBaris = collect(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])->map(fn ($g) => ['label' => $g, 'n' => (int) ($perGol[$g]['pendonor'] ?? 0)]);
                            $maksG = max(1, $golBaris->max('n'));
                            $Wg = 520; $Hg = 230; $bawahG = 28; $atasG = 26; $lebarG = $Wg / 8; $lbG = min(46, $lebarG - 16);
                        @endphp
                        <article class="panel">
                            <h3>Jumlah pendonor setiap golongan darah</h3>
                            <svg viewBox="0 0 {{ $Wg }} {{ $Hg }}" width="100%" role="img" aria-label="Grafik batang jumlah pendonor (orang) per golongan darah, angka tertulis di atas setiap batang">
                                <line x1="0" x2="{{ $Wg }}" y1="{{ $Hg - $bawahG }}" y2="{{ $Hg - $bawahG }}" stroke="var(--grid)"/>
                                @foreach ($golBaris as $i => $g)
                                    @php $xc = ($i + 0.5) * $lebarG; $tg = ($g['n'] / $maksG) * ($Hg - $bawahG - $atasG); @endphp
                                    <rect x="{{ $xc - $lbG / 2 }}" y="{{ $Hg - $bawahG - $tg }}" width="{{ $lbG }}" height="{{ max(2, $tg) }}" rx="3" fill="#d75c6a"><title>{{ $g['label'] }}: {{ $nf($g['n']) }} orang</title></rect>
                                    <text x="{{ $xc }}" y="{{ $Hg - $bawahG - max(2, $tg) - 7 }}" text-anchor="middle" class="angka-batang">{{ $nf($g['n']) }}</text>
                                    <text x="{{ $xc }}" y="{{ $Hg - 8 }}" text-anchor="middle">{{ $g['label'] }}</text>
                                @endforeach
                            </svg>
                        </article>
                    @endif
                </div>
            @endif
        </section>

        {{-- Kelompok 1: pelayanan donor (fakta pelayanan, tanggal jadwal) --}}
        <section class="bagian-analisis" aria-labelledby="pelayanan">
            <div class="judul-bagian"><h2 class="section-title" id="pelayanan">Pelayanan Donor</h2></div>
            @if (! $pelayanan)
                <div class="empty-state">Belum ada data pelayanan untuk periode ini.</div>
            @else
                <dl class="dashboard-summary admin-summary">
                    <div class="dashboard-summary-item"><dt class="summary-label">Jumlah pendaftaran donor</dt><dd class="summary-value">{{ $nf($pelayanan['pendaftaran']) }} <span class="summary-satuan">kali</span></dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Jumlah pendonor</dt><dd class="summary-value">{{ $nf($pelayanan['pendonor_berhasil']) }} <span class="summary-satuan">orang</span></dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Kantong darah terkumpul</dt><dd class="summary-value">{{ $nf($pelayanan['berhasil']) }} <span class="summary-satuan">kantong</span></dd><dd class="summary-sub">{{ $persen($pelayanan['berhasil'], $pelayanan['pendaftaran']) }} dari pendaftaran</dd></div>
                </dl>
            @endif

            <div class="panel-grid">
                @if ($pelayanan)
                    @php
                        // D2: satu grafik tahapan (CB 1528, 1538, 1541; PMK 91/2015 hlm. 53-54). Tinggi batang sebanding dengan jumlah pendaftaran;
                        // persentase kecil di bawah = dari tahap sebelumnya. Rincian tidak lolos seleksi ada di tabel alasan di sebelahnya.
                        $tahap = [
                            ['Pendaftaran', $pelayanan['pendaftaran'], '100% awal'],
                            ['Hadir / check-in', $pelayanan['hadir'], $persen($pelayanan['hadir'], $pelayanan['pendaftaran']).' dari pendaftaran'],
                            ['Lolos skrining', $pelayanan['layak'], $persen($pelayanan['layak'], $pelayanan['hadir']).' dari yang hadir'],
                            ['Donor berhasil', $pelayanan['berhasil'], $persen($pelayanan['berhasil'], $pelayanan['layak']).' dari yang lolos'],
                        ];
                    @endphp
                    <article class="panel panel-tahapan">
                        <h3>Tahapan pelayanan donor</h3>
                        <div class="corong" role="img" aria-label="Grafik batang tahapan pelayanan dari pendaftaran sampai donor berhasil, jumlah dan persentase tertulis di bawah setiap batang">
                            @foreach ($tahap as [$nama, $nilai, $keterangan])
                                @php $bagian = round($nilai / max(1, $pelayanan['pendaftaran']), 4); @endphp
                                <div class="tahap" title="{{ $nama }}: {{ $nf($nilai) }}">
                                    <div class="area-batang"><span class="ruang" style="flex-grow: {{ 1 - $bagian }}"></span><span class="batang-tahap" style="flex-grow: {{ $bagian }}"></span></div>
                                    <strong>{{ $nf($nilai) }}</strong>
                                    <span class="nama-tahap">{{ $nama }}</span>
                                    <small>{{ $keterangan }}</small>
                                </div>
                            @endforeach
                        </div>
                    </article>

                    @php $tidakLolos = $pelayanan['ditunda'] + $pelayanan['ditolak']; @endphp
                    @if ($tidakLolos > 0)
                        <article class="panel">
                            <h3>Alasan belum memenuhi kriteria</h3>
                            <div class="table-container"><table class="data-table table-compact tabel-alasan">
                                <thead><tr><th scope="col">Alasan</th><th scope="col" class="angka">Seleksi</th><th scope="col" class="angka">%</th></tr></thead>
                                <tbody>
                                @foreach ([['Kadar Hb di luar kriteria', $pelayanan['sebab_hb'], '#d75c6a'], ['Tekanan darah di luar kriteria', $pelayanan['sebab_tekanan_darah'], '#dc8a55'],
                                    ['Berat badan di bawah kriteria', $pelayanan['sebab_berat_badan'], '#e2b658'], ['Alasan lain (suhu, nadi, obat, dll)', $pelayanan['sebab_lain'], '#8c9bb0'],
                                    ['Penolakan permanen: riwayat penyakit', $pelayanan['ditolak'], '#795a9a']] as [$nama, $nilai, $warna])
                                    <tr><td><i class="titik" style="background: {{ $warna }}"></i>{{ $nama }}</td><td class="angka">{{ $nf($nilai) }}</td><td class="angka">{{ $persen($nilai, $tidakLolos) }}</td></tr>
                                @endforeach
                                <tr class="baris-total"><th scope="row">Total belum memenuhi kriteria</th><th class="angka">{{ $nf($tidakLolos) }}</th><th class="angka">100%</th></tr>
                                </tbody>
                            </table></div>
                        </article>
                    @endif
                @endif

                @if ($trenPelayanan)
                    {{-- D4 (CB 1530, 1542): satu seri pendaftaran dengan angka; drill-down tahun -> bulan, roll-up bulan -> tahun (Week 11 OLAP hlm. 14-16) --}}
                    @php
                        $maks = max(1, collect($trenPelayanan)->max(fn ($b) => $b['pendonor'] ?? 0));
                        $W = 1040; $H = 240; $bawah = 40; $lebarP = $W / count($trenPelayanan); $lb = min(56, $lebarP - 10);
                        $y = fn ($n) => $H - $bawah - ($n / $maks) * ($H - $bawah - 26);
                    @endphp
                    <article class="panel panel-lebar">
                        <div class="judul-panel">
                            <h3 id="tren">Jumlah pendonor per {{ ['tahun' => 'tahun', 'kuartal' => 'kuartal', 'bulan' => 'bulan'][$filter['per']] }}{{ $filter['tahun'] ? ' ('.$filter['tahun'].')' : ' ('.min($tahunTersedia).' - '.max($tahunTersedia).')' }}</h3>
                            <div class="kontrol-tren">
                            <form class="filter-judul" method="GET" action="{{ route('admin.analitik') }}#tren" aria-label="Tampilkan jumlah pendonor per bulan, kuartal, atau tahun">
                                @foreach (array_filter(\Illuminate\Support\Arr::except($filter, ['per'])) as $k => $val)<input type="hidden" name="{{ $k }}" value="{{ $val }}">@endforeach
                                @if (request('tanggal'))<input type="hidden" name="tanggal" value="{{ request('tanggal') }}">@endif
                                <label for="per">Tampilkan per</label>
                                @if ($filter['tahun'] === null)
                                    <select id="per" disabled aria-describedby="catatan-per"><option>Tahun</option></select>
                                @else
                                    <select id="per" name="per" onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()">
                                        <option value="bulan" @selected($filter['per'] === 'bulan')>Bulan</option>
                                        <option value="kuartal" @selected($filter['per'] === 'kuartal')>Kuartal</option>
                                    </select>
                                @endif
                                <noscript><button class="button button-secondary" type="submit">Lihat</button></noscript>
                            </form>
                            @if ($filter['tahun'] === null)<p class="catatan-periode" id="catatan-per">Semua tahun ditampilkan per tahun. Pilih satu tahun di Periode Analisis untuk melihat per bulan atau per kuartal.</p>@endif
                            </div>
                        </div>
                        <div class="viz-scroll">
                        <svg viewBox="0 0 {{ $W }} {{ $H }}" width="100%" role="img" aria-label="Grafik batang jumlah pendonor per {{ $filter['per'] }}, angka tertulis di atas setiap batang">
                            <line x1="0" x2="{{ $W }}" y1="{{ $H - $bawah }}" y2="{{ $H - $bawah }}" stroke="var(--grid)"/>
                            @foreach ($trenPelayanan as $i => $b)
                                @php $xc = ($i + 0.5) * $lebarP; $n = $b['pendonor']; @endphp
                                @if ($n !== null)
                                    <rect x="{{ $xc - $lb / 2 }}" y="{{ $y($n) }}" width="{{ $lb }}" height="{{ $H - $bawah - $y($n) }}" rx="3" fill="var(--series-1)" fill-opacity="{{ $b['status'] === 'akan_datang' ? '0.45' : '1' }}"><title>{{ $b['label'] }}{{ $filter['tahun'] ? ' '.$filter['tahun'] : '' }}: {{ $nf($n) }} pendonor</title></rect>
                                    <text x="{{ $xc }}" y="{{ $y($n) - 7 }}" text-anchor="middle" class="angka-batang">{{ $nf($n) }}</text>
                                @endif
                                <text x="{{ $xc }}" y="{{ $H - 22 }}" text-anchor="middle">{{ $b['label'] }}</text>
                                @if ($b['status'] !== 'lengkap')
                                    <text x="{{ $xc }}" y="{{ $H - 4 }}" text-anchor="middle" class="teks-status">{{ $b['status'] === 'berjalan' ? 'berjalan' : 'mendatang' }}</text>
                                @endif
                            @endforeach
                        </svg>
                        </div>
                    </article>
                @endif

                {{-- D5 (CB 1527, 1536, 1537, 1541): jumlah pendonor menurut berapa kali donor berhasil, satu batang per jumlah kali.
                     Tanpa kelompok 6-10 atau lebih dari 10 kali karena batas itu belum punya sumber; istilah "loyal" tidak dipakai.
                     Pendaftar yang belum pernah donor berhasil tidak ditampilkan, karena "pendonor" = orang yang pernah berhasil donor. --}}
                @if ($pelayanan && $frekuensiDonor['distribusi'])
                    @php
                        $distribusi = collect($frekuensiDonor['distribusi'])->except(0)->filter(fn ($o) => $o > 0);
                        $maksKali = (int) ($distribusi->keys()->max() ?? 0);
                        $barisFrek = [];
                        for ($k = 1; $k <= $maksKali; $k++) {
                            $orang = (int) $distribusi->get($k, 0);
                            $barisFrek[] = ['label' => $k.' kali', 'nilai' => $orang, 'teks' => $nf($orang).' orang', 'warna' => 'series-1', 'judul' => $k.' kali donor berhasil: '.$nf($orang).' orang'];
                        }
                        $totalPendonorFrek = (int) $distribusi->sum();
                        $ulang = (int) $distribusi->filter(fn ($o, $kali) => $kali >= 2)->sum();
                    @endphp
                    @if ($barisFrek)
                    <article class="panel panel-catatan">
                        <h3>Berapa kali pendonor sudah donor</h3>
                        <x-grafik-batang style="--lebar-label: 5rem" label="Grafik batang jumlah pendonor menurut berapa kali sudah donor berhasil, angka tertulis di setiap batang" :baris="$barisFrek" />
                        <p class="analisis-catatan">{{ $nf($ulang) }} dari {{ $nf($totalPendonorFrek) }} pendonor ({{ $persen($ulang, $totalPendonorFrek) }}) sudah donor lebih dari 1 kali.</p>
                    </article>
                    @endif
                @endif

                {{-- D6: pendonor (orang yang berhasil donor) per kelompok umur 5 tahunan (BPS) x jenis kelamin, dari dim_profil.
                     Umur dihitung pada tanggal jadwal, jadi satu orang bisa tercatat di dua kelompok umur bila berulang tahun di antara dua donor. --}}
                @if ($pelayanan && $profil)
                    @php $maksP = max(1, collect($profil)->flatten(1)->max('pendonor')); @endphp
                    <article class="panel">
                        <h3>Umur dan jenis kelamin pendonor</h3>
                        {{-- piramida umur: laki-laki ke kiri, perempuan ke kanan, satu baris per kelompok umur --}}
                        <div class="piramida" role="group" aria-label="Grafik batang jumlah pendonor (orang) per kelompok umur 5 tahunan dan jenis kelamin, laki-laki di kiri dan perempuan di kanan, angka tertulis di setiap batang">
                            <div class="piramida-baris piramida-kepala"><span style="--c:var(--jk-laki)">Laki-laki</span><span>Umur</span><span style="--c:var(--jk-perempuan)">Perempuan</span></div>
                            @foreach ($profil as $kel => $per)
                                @php $l = $per['Laki-laki']['pendonor']; $pr = $per['Perempuan']['pendonor']; @endphp
                                <div class="piramida-baris">
                                    <span class="sisi sisi-kiri" title="{{ $kel }} tahun, Laki-laki: {{ $nf($l) }} orang"><span class="batang-nilai">{{ $nf($l) }}</span><span class="batang" style="--w: {{ round($l / $maksP, 4) }}; --c: var(--jk-laki)"></span></span>
                                    <span class="piramida-label">{{ $kel }}</span>
                                    <span class="sisi" title="{{ $kel }} tahun, Perempuan: {{ $nf($pr) }} orang"><span class="batang" style="--w: {{ round($pr / $maksP, 4) }}; --c: var(--jk-perempuan)"></span><span class="batang-nilai">{{ $nf($pr) }}</span></span>
                                </div>
                            @endforeach
                        </div>
                    </article>
                @endif
            </div>
        </section>

        {{-- Kelompok 2: domisili (fakta pelayanan, snapshot domisili saat mendaftar, mengikuti filter tahun) --}}
        @php
            $labelCakupan = ['Belum terpetakan' => 'Alamat belum tercatat'];
            $namaTingkat = ['cakupan' => 'Cakupan wilayah', 'kota' => 'Kabupaten/Kota', 'kecamatan' => 'Kecamatan', 'kelurahan' => 'Kelurahan'];
        @endphp
        <section class="bagian-analisis" aria-labelledby="domisili">
            <div class="judul-bagian"><h2 class="section-title" id="domisili">Domisili Pendonor</h2></div>
            <article class="panel">
                <nav class="jalur-wilayah" aria-label="Tingkat wilayah">
                    @foreach ($jalurWilayah as $i => [$label, $lv, $kd])
                        @if ($i < count($jalurWilayah) - 1)
                            <a href="{{ $q(['level' => $lv, 'induk' => $kd], '#domisili') }}">{{ $labelCakupan[$label] ?? $label }}</a> <span aria-hidden="true">&rsaquo;</span>
                        @else
                            <strong aria-current="page">{{ $labelCakupan[$label] ?? $label }}</strong>
                        @endif
                    @endforeach
                    @if (count($jalurWilayah) > 1)
                        <a class="button button-secondary button-small" href="{{ $q(['level' => $jalurWilayah[count($jalurWilayah) - 2][1], 'induk' => $jalurWilayah[count($jalurWilayah) - 2][2]], '#domisili') }}">Kembali ke tingkat sebelumnya</a>
                    @endif
                </nav>
                @if ($wilayah['ditahan'])
                    <div class="empty-state">Rincian {{ strtolower($namaTingkat[$filter['level']]) }} belum dapat ditampilkan karena jumlah pendonor pada kelompok tersebut terlalu sedikit.</div>
                @elseif (! $wilayah['baris'])
                    <div class="empty-state">Belum ada data domisili pendaftaran.</div>
                @else
                    <div class="table-container"><table class="data-table table-compact">
                        <thead><tr><th scope="col">{{ $namaTingkat[$filter['level']] }}</th><th scope="col" class="angka">Pendaftaran</th><th scope="col" class="angka">Pendonor (orang)</th><th scope="col" class="angka">Donor berhasil</th>@if ($levelTurunan)<th scope="col">Rincian</th>@endif</tr></thead>
                        <tbody>
                        @foreach ($wilayah['baris'] as $r)
                            <tr>
                                <td>{{ $labelCakupan[$r['nama']] ?? $r['nama'] }}</td>
                                <td class="angka">{{ $nf($r['pendaftaran']) }}</td><td class="angka">{{ $nf($r['pendonor_unik']) }}</td><td class="angka">{{ $nf($r['berhasil']) }}</td>
                                @if ($levelTurunan)
                                <td class="aksi">
                                    @if ($r['kode'] !== 'BELUM_TERPETAKAN' && $r['kode'] !== '-1')
                                        <a href="{{ $q(['level' => $levelTurunan, 'induk' => $r['kode']], '#domisili') }}">Lihat rincian {{ strtolower($namaTingkat[$levelTurunan]) }}</a>
                                    @else
                                        -
                                    @endif
                                </td>
                                @endif
                            </tr>
                        @endforeach
                        @if ($wilayah['gabungan'])
                            <tr>
                                <td>{{ $wilayah['gabungan']['jumlah_wilayah'] }} {{ strtolower($namaTingkat[$filter['level']]) }} lain (digabung)</td>
                                <td class="angka">{{ $nf($wilayah['gabungan']['pendaftaran']) }}</td><td class="angka">{{ $nf($wilayah['gabungan']['pendonor_unik']) }}</td><td class="angka">{{ $nf($wilayah['gabungan']['berhasil']) }}</td>@if ($levelTurunan)<td>-</td>@endif
                            </tr>
                        @endif
                        </tbody>
                    </table></div>
                    <p class="analisis-catatan">
                        @unless ($rincianLengkap)Wilayah dengan kurang dari {{ $ambangPrivasi }} pendonor digabung agar pendonor tidak dapat dikenali. @endunless
                    </p>
                @endif
            </article>
        </section>

        {{-- Catatan metode dan sumber aturan, dipindah dari bawah grafik (revisi UI 8 Des 2026) --}}
        <details class="catatan-data">
            <summary>Catatan data dan sumber aturan</summary>
            <div class="catatan-isi">
                <h3>Persediaan</h3>
                <ul>
                    <li>Sel merah pada tabel persediaan berarti stok sama dengan atau kurang dari jumlah minimum. Hijau berarti di atas jumlah minimum. Kombinasi yang jumlah minimumnya belum ditetapkan admin tidak diberi warna dan tidak dihitung rendah. Kartu Stok rendah menghitung kombinasi komponen dan golongan yang berwarna merah dari seluruh kombinasi. Persediaan harian tidak dijumlahkan antarhari.</li>
                    <li>Jumlah minimum mengikuti metode Permenkes 91/2015 hlm. 191-192: rerata penggunaan harian dikali jumlah hari stok yang harus tersedia. Rujukan itu ditulis untuk bank darah rumah sakit dan memberi contoh 3, 4, atau 7 hari. Sistem ini memakai 3 hari, dengan pemakaian dihitung dari unit yang didistribusikan.</li>
                    @if ($dataSintetis)
                        <li>Volume data sintetis kecil, sehingga komponen dan golongan yang jarang dibuat hampir selalu tercatat rendah.</li>
                    @endif
                </ul>
                <h3>Periode dan grafik</h3>
                <ul>
                    <li>Periode Analisis memilih tahun untuk seluruh bagian Stok Unit Darah, Pelayanan Donor, dan Domisili. Persediaan harian memakai tanggal sendiri.</li>
                    <li>Pada grafik pendaftaran, satu tahun dapat dilihat per bulan (12 batang) atau per kuartal (Q1 Januari-Maret, Q2 April-Juni, Q3 Juli-September, Q4 Oktober-Desember). Semua tahun hanya ditampilkan per tahun.</li>
                    <li>Grafik jumlah pendonor menghitung orang berbeda yang berhasil donor pada periode itu. Orang yang donor di dua bulan berbeda dihitung di kedua bulan, jadi batang tidak boleh dijumlahkan menjadi angka kuartal atau tahun. Angka 0 berarti tidak ada donor berhasil pada periode itu. Periode setelah tanggal pembaruan data belum punya data, sehingga tanpa batang.</li>
                </ul>
                <h3>Unit darah</h3>
                <ul>
                    <li>Unit dikelompokkan menurut tanggal pembuatan. Status dinilai pada tanggal data diperbarui.</li>
                    <li>Satu kantong dari satu donor berhasil dapat diolah menjadi beberapa komponen, sehingga jumlah unit lebih banyak daripada jumlah kantong. Tiap komponen bisa terdistribusi atau kedaluwarsa pada waktu berbeda, jadi status dihitung per unit komponen.</li>
                    <li>Unit baru boleh didistribusikan sesudah lulus pelulusan: golongan darah ABO dan Rhesus sudah dikonfirmasi dan hasil uji saring IMLTD non reaktif (Permenkes 91/2015 hlm. 36). Kedaluwarsa berarti unit lulus uji tetapi tidak terdistribusi sampai melewati tanggal kedaluwarsa.</li>
                    <li>Filter golongan darah hanya berlaku untuk bagian Stok Unit Darah.</li>
                    @if (! empty($unitDarah['nama']))
                        <li>{{ collect($unitDarah['nama'])->map(fn ($nama, $kode) => $kode.' = '.$nama)->implode(', ') }}.</li>
                    @endif
                </ul>
                <h3>Pelayanan donor</h3>
                <ul>
                    <li>Pendaftaran dikelompokkan menurut tanggal jadwal donor. Persentase kecil di bawah setiap batang tahapan dihitung terhadap tahap sebelumnya.</li>
                    <li>Seleksi memakai kriteria Permenkes 91/2015 hlm. 56-57: usia minimal 17 tahun, berat badan minimal 45 kg untuk kantong 350 mL (55 kg untuk 450 mL), tekanan darah sistolik 90-160 dan diastolik 60-100 mmHg dengan selisih lebih dari 20 mmHg, denyut nadi 50-100 per menit, suhu tubuh 36,5-37,5 derajat Celsius, dan hemoglobin 12,5-17 g/dL. Alasan lain pada tabel alasan berarti ditunda karena sebab di luar Hb, tekanan darah, dan berat badan, misalnya suhu tubuh atau denyut nadi di luar batas, atau alasan lain yang dicatat petugas seperti sedang minum obat. Satu pendaftaran dapat ditunda karena lebih dari satu penyebab.</li>
                    <li>Donor darah lengkap berjarak minimal 2 bulan, paling banyak 6 kali setahun untuk laki-laki dan 4 kali setahun untuk perempuan (Permenkes 91/2015 hlm. 64). Setiap pendonor dihitung sekali menurut jumlah donor berhasil.</li>
                    <li>Kelompok umur lima tahunan mengikuti penyajian kelompok umur penduduk BPS (Sensus Penduduk 2022). Pendonor pertama kali di atas 60 tahun dan pendonor ulang di atas 65 tahun hanya dengan pertimbangan medis khusus (Permenkes 91/2015 hlm. 56). Umur dihitung pada tanggal jadwal, sehingga satu pendonor dapat tercatat di dua kelompok umur.</li>
                </ul>
                <h3>Domisili</h3>
                <ul>
                    <li>Domisili adalah alamat yang tercatat saat pendaftaran jadwal donor dan mengikuti pilihan tahun. Angka menggambarkan pendonor yang dilayani UDD, bukan tingkat partisipasi penduduk. Pendonor dari luar {{ $kota }} tetap ditampilkan karena dilayani UDD yang sama.</li>
                    <li>Alamat belum tercatat berarti pendaftaran yang tidak menyimpan alamat saat mendaftar, yaitu pendaftaran sebelum pencatatan alamat dimulai atau dari akun pendonor yang belum mengisi alamat. Alamat ini tidak diisi dengan alamat terkini pendonor supaya domisili saat mendaftar tidak salah.</li>
                    <li>Kode dan nama kabupaten/kota, kecamatan, dan kelurahan/desa mengikuti Keputusan Menteri Dalam Negeri Nomor 300.2.2-2138 Tahun 2025 tentang kode, data wilayah administrasi pemerintahan, dan pulau.</li>
                    <li>Wilayah dengan pendonor terlalu sedikit ditampilkan bersama dalam satu baris agar identitas pendonor tidak dapat ditebak.</li>
                </ul>
                <h3>Sumber</h3>
                <ol>
                    <li>Peraturan Menteri Kesehatan RI Nomor 91 Tahun 2015 tentang Standar Pelayanan Transfusi Darah: <a href="https://peraturan.bpk.go.id/Download/107583/Permenkes%20Nomor%2091%20Tahun%202015.pdf" target="_blank" rel="noopener noreferrer">peraturan.bpk.go.id</a>.</li>
                    <li>Badan Pusat Statistik, Sensus Penduduk 2022, tabel penduduk menurut kelompok umur: <a href="https://sensus.bps.go.id/topik/tabular/sp2022/188/1/2" target="_blank" rel="noopener noreferrer">sensus.bps.go.id</a>.</li>
                    <li>Kementerian Dalam Negeri, Kepmendagri Nomor 300.2.2-2138 Tahun 2025, kode dan data wilayah administrasi pemerintahan.</li>
                </ol>
            </div>
        </details>
    @endif
</div>
@if ($tersedia ?? false)
<script>
// Tautan dan filter di dalam bagian (golongan darah, wilayah domisili, tanggal persediaan) diganti di tempat tanpa memuat ulang halaman,
// jadi posisi gulir tidak kembali ke atas. Tanpa JavaScript, tautan tetap jalan biasa dan kembali ke bagiannya lewat #id.
(() => {
    const akar = document.querySelector('.viz-root');
    if (!akar || !window.fetch || !window.DOMParser) return;

    async function ganti(url, pemicu) {
        const bagian = pemicu.closest('.bagian-analisis');
        bagian.setAttribute('aria-busy', 'true');
        try {
            const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (!res.ok || !res.url.includes('/admin/analitik')) throw new Error('status ' + res.status);
            const baru = new DOMParser().parseFromString(await res.text(), 'text/html');
            // semua bagian ikut diganti supaya nilai filter tersembunyi di form lain tetap sama dengan alamat halaman
            const lama = akar.querySelectorAll('.bagian-analisis');
            const pengganti = baru.querySelectorAll('.viz-root .bagian-analisis');
            if (lama.length !== pengganti.length) throw new Error('struktur berbeda');
            const filterAtas = akar.querySelector('.kepala-analisis form');
            const filterAtasBaru = baru.querySelector('.viz-root .kepala-analisis form');
            const idFokus = document.activeElement && document.activeElement.id;
            const indeks = [...lama].indexOf(bagian);
            lama.forEach((el, i) => el.replaceWith(pengganti[i]));
            if (filterAtas && filterAtasBaru) filterAtas.replaceWith(filterAtasBaru);
            history.replaceState(null, '', url.split('#')[0]);
            const tujuan = (idFokus && document.getElementById(idFokus)) || pengganti[indeks].querySelector('h2');
            if (tujuan) { if (tujuan.tagName === 'H2') tujuan.setAttribute('tabindex', '-1'); tujuan.focus({ preventScroll: true }); }
        } catch (e) {
            window.location.href = url; // cadangan: muat ulang biasa
        } finally {
            bagian.removeAttribute('aria-busy');
        }
    }

    akar.addEventListener('click', (e) => {
        const a = e.target.closest('.bagian-analisis a[href]');
        if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        const url = new URL(a.href, location.href);
        if (url.origin !== location.origin || url.pathname !== location.pathname) return;
        e.preventDefault();
        ganti(url.href, a);
    });

    akar.addEventListener('submit', (e) => {
        const form = e.target.closest('.bagian-analisis form');
        if (!form || (form.method || 'get').toLowerCase() !== 'get') return;
        e.preventDefault();
        const url = new URL(form.action, location.href);
        url.search = new URLSearchParams(new FormData(form)).toString();
        ganti(url.href, form);
    });
})();
</script>
@endif
@endsection
