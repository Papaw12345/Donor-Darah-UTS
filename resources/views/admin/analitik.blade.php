@extends('layouts.app')

@section('title', 'Analisis Donor | Donor Darah UDD')

@php
    $nf = fn ($n) => $n === null ? 'Belum ada data' : number_format($n, 0, ',', '.');
    $persen = fn ($n, $d) => $d > 0 ? number_format($n / $d * 100, 1, ',', '.').'%' : '-';
    $q = fn (array $ubah) => route('admin.analitik', array_filter(array_merge($filter, $ubah), fn ($x) => $x !== null && $x !== ''));
    $tgl = fn ($t) => \Carbon\Carbon::parse($t)->locale('id')->translatedFormat('j F Y');
    $lingkupTahun = $filter['tahun'] ? 'Tahun '.$filter['tahun'] : 'Semua tahun';
    $lingkupGolongan = $filter['abo'] ? 'golongan '.$filter['abo'] : 'semua golongan';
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
        @if ($tersedia ?? false)
            <form class="analisis-filter" method="GET" action="{{ route('admin.analitik') }}" aria-label="Filter analisis">
                <div class="form-field">
                    <label for="tahun">Tahun</label>
                    <select id="tahun" name="tahun">
                        <option value="">Semua tahun</option>
                        @foreach ($tahunTersedia as $t)
                            <option value="{{ $t }}" @selected($filter['tahun'] === $t)>{{ $t }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label for="abo">Golongan darah</label>
                    <select id="abo" name="abo">
                        <option value="">Semua golongan</option>
                        @foreach (['A', 'B', 'AB', 'O'] as $g)
                            <option value="{{ $g }}" @selected($filter['abo'] === $g)>{{ $g }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($filter['level'] !== 'cakupan')
                    <input type="hidden" name="level" value="{{ $filter['level'] }}"><input type="hidden" name="induk" value="{{ $filter['induk'] }}">
                @endif
                <button class="button button-primary" type="submit">Tampilkan</button>
                <a class="button button-secondary" href="{{ route('admin.analitik') }}">Atur ulang</a>
            </form>
        @endif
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
            <a href="#pelayanan">Pelayanan donor</a>
            <a href="#unit-darah">Unit darah</a>
            <a href="#domisili">Domisili</a>
            <a href="#persediaan">Persediaan</a>
        </nav>

        {{-- Kelompok 1: pelayanan donor (fakta pelayanan, tanggal jadwal) --}}
        <section class="bagian-analisis" aria-labelledby="pelayanan">
            <div class="judul-bagian"><h2 class="section-title" id="pelayanan">Pelayanan Donor</h2><span class="lingkup">{{ $lingkupTahun }}</span></div>
            @if (! $pelayanan)
                <div class="empty-state">Belum ada data pelayanan untuk periode ini.</div>
            @else
                <dl class="dashboard-summary admin-summary">
                    <div class="dashboard-summary-item"><dt class="summary-label">Total pendaftaran donor darah</dt><dd class="summary-value">{{ $nf($pelayanan['pendaftaran']) }}</dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Total pendonor</dt><dd class="summary-value">{{ $nf($pelayanan['pendonor_unik']) }}</dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Tingkat kehadiran</dt><dd class="summary-value">{{ $persen($pelayanan['hadir'], $pelayanan['pendaftaran']) }}</dd><dd class="summary-sub">{{ $nf($pelayanan['hadir']) }} dari {{ $nf($pelayanan['pendaftaran']) }} pendaftaran</dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Tingkat donor berhasil</dt><dd class="summary-value">{{ $persen($pelayanan['berhasil'], $pelayanan['pendaftaran']) }}</dd><dd class="summary-sub">{{ $nf($pelayanan['berhasil']) }} dari {{ $nf($pelayanan['pendaftaran']) }} pendaftaran</dd></div>
                </dl>
            @endif

            <div class="panel-grid">
                @if ($pelayanan)
                    @php
                        // D2: satu grafik tahapan; di bawah tiap tahap, pendaftaran yang berhenti di tahap itu (CB 1528, 1538, 1541; PMK 91/2015 hlm. 53-54)
                        $tahap = [
                            ['Pendaftaran', $pelayanan['pendaftaran'], [['Dibatalkan', $pelayanan['dibatalkan']], ['Tidak hadir', $pelayanan['tidak_hadir']],
                                ['Dihentikan pada praseleksi kuesioner', $pelayanan['dihentikan']], ['Masih terjadwal (jadwal belum selesai)', $pelayanan['terbuka']]]],
                            ['Hadir (check-in)', $pelayanan['hadir'], [['Tidak lolos seleksi (ditunda atau ditolak)', $pelayanan['hadir'] - $pelayanan['layak']]]],
                            ['Lolos seleksi', $pelayanan['layak'], [['Gagal saat pengambilan', $pelayanan['gagal']]]],
                            ['Donor berhasil', $pelayanan['berhasil'], []],
                        ];
                        $barisTahap = [];
                        foreach ($tahap as [$nama, $nilai, $berhenti]) {
                            $barisTahap[] = ['label' => $nama, 'nilai' => $nilai, 'teks' => $nf($nilai).' ('.$persen($nilai, $pelayanan['pendaftaran']).')'];
                            foreach ($berhenti as [$sebab, $n]) {
                                $barisTahap[] = ['label' => $sebab, 'nilai' => $n, 'teks' => $nf($n), 'kecil' => true, 'warna' => 'ink-2',
                                    'judul' => $sebab.': '.$persen($n, $pelayanan['pendaftaran']).' dari pendaftaran'];
                            }
                        }
                    @endphp
                    <article class="panel panel-lebar">
                        <h3>Tahapan pendaftaran donor darah</h3>
                        <x-grafik-batang class="label-lebar" label="Grafik tahapan pendaftaran donor darah dari pendaftaran sampai donor berhasil, dengan jumlah pendaftaran yang berhenti di setiap tahap" :baris="$barisTahap" :maks="$pelayanan['pendaftaran']" />
                    </article>

                    @php $tidakLolos = $pelayanan['ditunda'] + $pelayanan['ditolak']; @endphp
                    @if ($tidakLolos > 0)
                        <article class="panel">
                            <h3>Penyebab tidak lolos seleksi</h3>
                            <div class="table-container"><table class="data-table table-compact">
                                <thead><tr><th scope="col">Penyebab</th><th scope="col" class="angka">Pendaftaran</th><th scope="col" class="angka">Persentase</th></tr></thead>
                                <tbody>
                                @foreach ([['Kadar Hb di luar 12,5-17 g/dL', $pelayanan['sebab_hb']], ['Tekanan darah di luar batas', $pelayanan['sebab_tekanan_darah']],
                                    ['Berat badan kurang dari 45 kg', $pelayanan['sebab_berat_badan']], ['Sebab lain', $pelayanan['sebab_lain']],
                                    ['Ditolak permanen karena riwayat kesehatan', $pelayanan['ditolak']]] as [$nama, $nilai])
                                    <tr><td>{{ $nama }}</td><td class="angka">{{ $nf($nilai) }}</td><td class="angka">{{ $persen($nilai, $tidakLolos) }}</td></tr>
                                @endforeach
                                <tr><th scope="row">Total tidak lolos seleksi</th><th class="angka">{{ $nf($tidakLolos) }}</th><th class="angka"></th></tr>
                                </tbody>
                            </table></div>
                        </article>
                    @endif
                @endif

                @if ($trenPelayanan)
                    {{-- D4 (CB 1530, 1542): satu seri pendaftaran dengan angka; drill-down tahun -> bulan, roll-up bulan -> tahun (Week 11 OLAP hlm. 14-16) --}}
                    @php
                        $maks = max(1, collect($trenPelayanan)->max(fn ($b) => $b['pendaftaran'] ?? 0));
                        $W = 520; $H = 240; $bawah = 40; $lebarP = $W / count($trenPelayanan); $lb = min(56, $lebarP - 10);
                        $y = fn ($n) => $H - $bawah - ($n / $maks) * ($H - $bawah - 26);
                    @endphp
                    <article class="panel">
                        <div class="judul-panel">
                            <h3 id="tren">Pendaftaran donor darah {{ $filter['tahun'] ? 'per bulan, tahun '.$filter['tahun'] : 'per tahun' }}</h3>
                            @if ($filter['tahun'])
                                <a class="button button-secondary button-small" href="{{ $q(['tahun' => null]) }}#tren">Kembali ke per tahun</a>
                            @endif
                        </div>
                        <div class="viz-scroll">
                        <svg viewBox="0 0 {{ $W }} {{ $H }}" width="100%" role="img" aria-label="Grafik batang jumlah pendaftaran donor darah {{ $filter['tahun'] ? 'per bulan' : 'per tahun' }}, angka tertulis di atas setiap batang">
                            <line x1="0" x2="{{ $W }}" y1="{{ $H - $bawah }}" y2="{{ $H - $bawah }}" stroke="var(--grid)"/>
                            @foreach ($trenPelayanan as $i => $b)
                                @php $xc = ($i + 0.5) * $lebarP; $n = $b['pendaftaran']; @endphp
                                @if ($n !== null)
                                    <rect x="{{ $xc - $lb / 2 }}" y="{{ $y($n) }}" width="{{ $lb }}" height="{{ $H - $bawah - $y($n) }}" rx="3" fill="var(--series-1)" fill-opacity="{{ $b['status'] === 'akan_datang' ? '0.45' : '1' }}"><title>{{ $b['label'] }}{{ $filter['tahun'] ? ' '.$filter['tahun'] : '' }}: {{ $nf($n) }} pendaftaran{{ $b['status'] === 'akan_datang' ? ' (jadwal mendatang)' : '' }}</title></rect>
                                    <text x="{{ $xc }}" y="{{ $y($n) - 7 }}" text-anchor="middle" class="angka-batang">{{ $nf($n) }}</text>
                                @endif
                                @if ($filter['tahun'])
                                    <text x="{{ $xc }}" y="{{ $H - 22 }}" text-anchor="middle">{{ $b['label'] }}</text>
                                @else
                                    <a href="{{ $q(['tahun' => $b['kunci']]) }}#tren" class="tautan-sumbu"><text x="{{ $xc }}" y="{{ $H - 22 }}" text-anchor="middle">{{ $b['label'] }}</text></a>
                                @endif
                                @if ($b['status'] !== 'lengkap')
                                    <text x="{{ $xc }}" y="{{ $H - 4 }}" text-anchor="middle" class="teks-status">{{ $b['status'] === 'berjalan' ? 'berjalan' : 'mendatang' }}</text>
                                @endif
                            @endforeach
                        </svg>
                        </div>
                    </article>
                @endif

                {{-- D5 (CB 1527, 1536, 1537, 1541): pendonor menurut berapa kali donor berhasil; kelompok contoh dosen sebagai warna dan legenda --}}
                @if ($pelayanan && $frekuensiDonor['distribusi'])
                    @php
                        $kelompokWarna = ['Belum pernah donor berhasil' => 'ink-2', '1-5 kali' => 'series-1', '6-10 kali' => 'series-3', 'Lebih dari 10 kali' => 'series-2'];
                        $warnaKali = fn ($k) => $k === 0 ? 'ink-2' : ($k <= 5 ? 'series-1' : ($k <= 10 ? 'series-3' : 'series-2'));
                        $barisFrek = collect($frekuensiDonor['distribusi'])->map(fn ($orang, $kali) => ['label' => $kali.' kali', 'nilai' => $orang,
                            'teks' => $nf($orang), 'warna' => $warnaKali($kali), 'judul' => $kali.' kali donor berhasil: '.$nf($orang).' pendonor'])->values()->all();
                    @endphp
                    <article class="panel">
                        <h3>Pendonor menurut jumlah donor berhasil</h3>
                        <x-grafik-batang label="Grafik batang jumlah pendonor menurut berapa kali donor berhasil, angka tertulis di setiap batang" :baris="$barisFrek" />
                        <div class="viz-legend viz-legend-bawah">
                            @foreach ($frekuensiDonor['kelompok'] as $nama => $orang)
                                <span style="--c:var(--{{ $kelompokWarna[$nama] }})">{{ $nama }} <strong>{{ $nf($orang) }}</strong></span>
                            @endforeach
                        </div>
                    </article>
                @endif

                {{-- D6: profil pendaftar per kelompok umur 5 tahunan (BPS) x jenis kelamin, dari dim_profil --}}
                @if ($pelayanan && $profil)
                    @php $maksP = max(1, collect($profil)->flatten(1)->max('pendaftaran')); @endphp
                    <article class="panel">
                        <h3>Umur dan jenis kelamin pendaftar</h3>
                        {{-- piramida umur: laki-laki ke kiri, perempuan ke kanan, satu baris per kelompok umur --}}
                        <div class="piramida" role="group" aria-label="Grafik batang jumlah pendaftaran per kelompok umur 5 tahunan dan jenis kelamin, laki-laki di kiri dan perempuan di kanan, angka tertulis di setiap batang">
                            <div class="piramida-baris piramida-kepala"><span style="--c:var(--series-1)">Laki-laki</span><span>Umur</span><span style="--c:var(--series-2)">Perempuan</span></div>
                            @foreach ($profil as $kel => $per)
                                @php $l = $per['Laki-laki']['pendaftaran']; $pr = $per['Perempuan']['pendaftaran']; @endphp
                                <div class="piramida-baris">
                                    <span class="sisi sisi-kiri" title="{{ $kel }} tahun, Laki-laki: {{ $nf($l) }} pendaftaran"><span class="batang-nilai">{{ $nf($l) }}</span><span class="batang" style="--w: {{ round($l / $maksP, 4) }}; --c: var(--series-1)"></span></span>
                                    <span class="piramida-label">{{ $kel }}{{ in_array($kel, ['60-64', '65+'], true) ? ' *' : '' }}</span>
                                    <span class="sisi" title="{{ $kel }} tahun, Perempuan: {{ $nf($pr) }} pendaftaran"><span class="batang" style="--w: {{ round($pr / $maksP, 4) }}; --c: var(--series-2)"></span><span class="batang-nilai">{{ $nf($pr) }}</span></span>
                                </div>
                            @endforeach
                        </div>
                        <details>
                            <summary>Rincian per kelompok umur</summary>
                            <div class="table-container"><table class="data-table table-compact">
                                <thead><tr><th scope="col">Umur</th><th scope="col">Jenis kelamin</th><th scope="col" class="angka">Pendonor (orang)</th><th scope="col" class="angka">Donor berhasil</th><th scope="col" class="angka">Seleksi ditunda</th></tr></thead>
                                <tbody>@foreach ($profil as $kel => $per)@foreach ($per as $nama => $v)<tr><td>{{ $kel }} tahun</td><td>{{ $nama }}</td><td class="angka">{{ $nf($v['pendonor']) }}</td><td class="angka">{{ $nf($v['berhasil']) }}</td><td class="angka">{{ $nf($v['ditunda']) }}</td></tr>@endforeach @endforeach</tbody>
                            </table></div>
                        </details>
                    </article>
                @endif
            </div>
        </section>

        {{-- Kelompok 3: pemakaian unit darah (fakta unit darah, tanggal pembuatan unit) --}}
        <section class="bagian-analisis" aria-labelledby="unit-darah">
            <div class="judul-bagian"><h2 class="section-title" id="unit-darah">Pemakaian Unit Darah</h2><span class="lingkup">{{ $lingkupTahun }}, {{ $lingkupGolongan }}</span></div>
            @if (! $unitDarah)
                <div class="empty-state">Belum ada data unit darah untuk pilihan ini.</div>
            @else
                @php $tu = $unitDarah['total']; @endphp
                <dl class="dashboard-summary admin-summary">
                    <div class="dashboard-summary-item"><dt class="summary-label">Unit darah dibuat</dt><dd class="summary-value">{{ $nf($tu['unit']) }}</dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Didistribusikan</dt><dd class="summary-value">{{ $persen($tu['didistribusikan'], $tu['unit']) }}</dd><dd class="summary-sub">{{ $nf($tu['didistribusikan']) }} unit</dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Kedaluwarsa</dt><dd class="summary-value">{{ $persen($tu['kedaluwarsa'], $tu['unit']) }}</dd><dd class="summary-sub">{{ $nf($tu['kedaluwarsa']) }} unit</dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Tidak lulus pelulusan</dt><dd class="summary-value">{{ $persen($tu['tidak_lulus'], $tu['unit']) }}</dd><dd class="summary-sub">{{ $nf($tu['tidak_lulus']) }} unit</dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Belum didistribusikan</dt><dd class="summary-value">{{ $nf($tu['belum_keluar']) }}</dd></div>
                </dl>

                <div class="panel-grid">
                    <article class="panel">
                        <h3>Status unit menurut komponen</h3>
                        <div class="viz-legend"><span style="--c:var(--series-1)">Didistribusikan</span><span style="--c:var(--series-2)">Kedaluwarsa</span><span style="--c:var(--series-3)">Tidak lulus pelulusan</span><span style="--c:var(--grid-kuat)">Belum didistribusikan</span></div>
                        <div class="grafik-batang grafik-tumpuk" role="group" aria-label="Grafik batang bertumpuk persentase unit didistribusikan, kedaluwarsa, tidak lulus pelulusan, dan belum didistribusikan per komponen">
                            @foreach ($unitDarah['komponen'] as $kode => $k)
                                <div class="batang-baris">
                                    <span class="batang-label"><abbr title="{{ $unitDarah['nama'][$kode] ?? $kode }}">{{ $kode }}</abbr></span>
                                    <span class="batang-trek">
                                        <span class="tumpuk">
                                            @foreach ([[$k['didistribusikan'], 'series-1', 'didistribusikan'], [$k['kedaluwarsa'], 'series-2', 'kedaluwarsa'],
                                                [$k['ditolak'], 'series-3', 'tidak lulus pelulusan'], [$k['tersedia'] + $k['menunggu'], 'grid-kuat', 'belum didistribusikan']] as [$nilai, $warna, $nama])
                                                @if ($nilai > 0)<span style="flex-grow: {{ $nilai }}; --c: var(--{{ $warna }})" title="{{ $kode }}: {{ $nf($nilai) }} unit {{ $nama }} ({{ $persen($nilai, $k['unit']) }})"></span>@endif
                                            @endforeach
                                        </span>
                                        <span class="batang-nilai">{{ $nf($k['unit']) }} unit</span>
                                    </span>
                                </div>
                            @endforeach
                        </div>
                        <details>
                            <summary>Jumlah unit per status</summary>
                            <div class="table-container"><table class="data-table table-compact">
                                <thead><tr><th scope="col">Komponen</th><th scope="col" class="angka">Didistribusikan</th><th scope="col" class="angka">Kedaluwarsa</th><th scope="col" class="angka">Tidak lulus</th><th scope="col" class="angka">Belum didistribusikan</th><th scope="col" class="angka">Rata-rata hari sampai didistribusikan</th></tr></thead>
                                <tbody>
                                @foreach ($unitDarah['komponen'] as $kode => $k)
                                    <tr>
                                        <th scope="row"><abbr title="{{ $unitDarah['nama'][$kode] ?? $kode }}">{{ $kode }}</abbr></th>
                                        <td class="angka">{{ $nf($k['didistribusikan']) }}</td><td class="angka">{{ $nf($k['kedaluwarsa']) }}</td>
                                        <td class="angka">{{ $nf($k['ditolak']) }}</td><td class="angka">{{ $nf($k['tersedia'] + $k['menunggu']) }}</td>
                                        <td class="angka">{{ $k['rata_hari'] === null ? '-' : number_format($k['rata_hari'], 1, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table></div>
                        </details>
                    </article>

                    @if ($unitDarah['golongan'])
                        <article class="panel">
                            <h3>Pendonor menurut golongan darah</h3>
                            <x-grafik-batang label="Grafik batang jumlah pendonor per golongan darah, angka tertulis di setiap batang, diikuti jumlah unit darah yang dibuat" :maks="collect($unitDarah['golongan'])->max('pendonor')"
                                :baris="collect($unitDarah['golongan'])->map(fn ($g) => ['label' => $g['label'], 'nilai' => $g['pendonor'], 'teks' => $nf($g['pendonor']),
                                    'tambahan' => $nf($g['unit']).' unit', 'judul' => 'Golongan '.$g['label'].': '.$nf($g['pendonor']).' pendonor, '.$nf($g['unit']).' unit'])->all()" />
                        </article>
                    @endif
                </div>
            @endif
        </section>

        {{-- Kelompok 2: domisili (fakta pelayanan, snapshot domisili saat mendaftar, seluruh periode) --}}
        @php
            $labelCakupan = ['KOTA_FOKUS' => $kota.' (kota fokus)', 'LUAR_KOTA_FOKUS' => 'Luar '.$kota, 'BELUM_TERPETAKAN' => 'Domisili belum terpetakan'];
            $namaTingkat = ['cakupan' => 'Cakupan wilayah', 'kota' => 'Kabupaten/Kota', 'kecamatan' => 'Kecamatan', 'kelurahan' => 'Kelurahan'];
        @endphp
        <section class="bagian-analisis" aria-labelledby="domisili">
            <div class="judul-bagian"><h2 class="section-title" id="domisili">Domisili Pendonor</h2><span class="lingkup">Seluruh periode</span></div>
            <article class="panel">
                <nav class="jalur-wilayah" aria-label="Tingkat wilayah">
                    @foreach ($jalurWilayah as $i => [$label, $lv, $kd])
                        @if ($i < count($jalurWilayah) - 1)
                            <a href="{{ $q(['level' => $lv, 'induk' => $kd]) }}">{{ $labelCakupan[$label] ?? $label }}</a> <span aria-hidden="true">&rsaquo;</span>
                        @else
                            <strong aria-current="page">{{ $labelCakupan[$label] ?? $label }}</strong>
                        @endif
                    @endforeach
                    @if (count($jalurWilayah) > 1)
                        <a class="button button-secondary button-small" href="{{ $q(['level' => $jalurWilayah[count($jalurWilayah) - 2][1], 'induk' => $jalurWilayah[count($jalurWilayah) - 2][2]]) }}">Kembali ke tingkat sebelumnya</a>
                    @endif
                </nav>
                @if ($wilayah['ditahan'])
                    <div class="empty-state">Rincian {{ strtolower($namaTingkat[$filter['level']]) }} belum dapat ditampilkan karena jumlah pendonor pada kelompok tersebut terlalu sedikit.</div>
                @elseif (! $wilayah['baris'])
                    <div class="empty-state">Belum ada data domisili pendaftaran.</div>
                @else
                    <div class="table-container"><table class="data-table table-compact">
                        <thead><tr><th scope="col">{{ $namaTingkat[$filter['level']] }}</th><th scope="col" class="angka">Pendaftaran</th><th scope="col" class="angka">Pendonor (orang)</th><th scope="col" class="angka">Donor berhasil</th><th scope="col">Rincian</th></tr></thead>
                        <tbody>
                        @foreach ($wilayah['baris'] as $r)
                            <tr>
                                <td>{{ $labelCakupan[$r['nama']] ?? $r['nama'] }}</td>
                                <td class="angka">{{ $nf($r['pendaftaran']) }}</td><td class="angka">{{ $nf($r['pendonor_unik']) }}</td><td class="angka">{{ $nf($r['berhasil']) }}</td>
                                <td class="aksi">
                                    @if ($levelTurunan && $r['kode'] !== 'BELUM_TERPETAKAN' && $r['kode'] !== '-1')
                                        <a href="{{ $q(['level' => $levelTurunan, 'induk' => $r['kode']]) }}">Lihat rincian {{ strtolower($namaTingkat[$levelTurunan]) }}</a>
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        @if ($wilayah['gabungan'])
                            <tr>
                                <td>{{ $wilayah['gabungan']['jumlah_wilayah'] }} {{ strtolower($namaTingkat[$filter['level']]) }} lain (digabung)</td>
                                <td class="angka">{{ $nf($wilayah['gabungan']['pendaftaran']) }}</td><td class="angka">{{ $nf($wilayah['gabungan']['pendonor_unik']) }}</td><td class="angka">{{ $nf($wilayah['gabungan']['berhasil']) }}</td><td>-</td>
                            </tr>
                        @endif
                        </tbody>
                    </table></div>
                    <p class="analisis-catatan">
                        @unless ($rincianLengkap)Wilayah dengan kurang dari {{ $ambangPrivasi }} pendonor digabung agar pendonor tidak dapat dikenali. @endunless
                        Jumlah pendonor antarbaris tidak dijumlahkan karena satu pendonor dapat mendaftar dengan domisili berbeda.
                    </p>
                @endif
            </article>
        </section>

        {{-- Kelompok 4: persediaan (fakta persediaan harian, tidak dijumlah antarhari) --}}
        @php $rekonstruksi = in_array('REKONSTRUKSI_MODEL', $persediaan['dasar'] ?? [], true); @endphp
        @php $tanpaAmbangTeks = $dataSintetis ? "Tidak pernah didistribusikan, kebutuhannya tidak bisa dihitung" : "Jumlah minimum belum ditetapkan"; @endphp
        <section class="bagian-analisis" aria-labelledby="persediaan">
            <div class="judul-bagian">
                <h2 class="section-title" id="persediaan">Persediaan Darah UDD {{ $kota }}</h2>
                <span class="lingkup">{{ $tanggalPersediaan ? $tgl($tanggalPersediaan) : 'Belum ada tanggal' }}, {{ $lingkupGolongan }}</span>
            </div>
            <form class="analisis-filter" method="GET" action="{{ route('admin.analitik') }}">
                @foreach (array_filter($filter) as $k => $val)<input type="hidden" name="{{ $k }}" value="{{ $val }}">@endforeach
                <div class="form-field"><label for="tanggal">Tanggal persediaan</label>
                    <input id="tanggal" type="date" name="tanggal" value="{{ $tanggalPersediaan }}" min="{{ $rentangPersediaan['awal'] }}" max="{{ $rentangPersediaan['akhir'] }}" aria-describedby="rentang-tanggal"></div>
                <button class="button button-secondary" type="submit">Lihat</button>
                @if ($rentangPersediaan['akhir'])
                    <p class="analisis-catatan" id="rentang-tanggal">Data tersedia {{ $tgl($rentangPersediaan['awal']) }} sampai {{ $tgl($rentangPersediaan['akhir']) }}</p>
                @endif
            </form>
            @if (! $rentangPersediaan['akhir'])
                <div class="empty-state">Belum ada data persediaan.</div>
            @elseif (! $persediaan)
                <div class="empty-state">Data persediaan untuk tanggal ini tidak tersedia. Pilih tanggal dalam rentang data di atas.</div>
            @else
                <article class="panel">
                    <h3>Persediaan per komponen dan golongan</h3>
                    <div class="table-container"><table class="data-table table-compact tabel-persediaan">
                        <thead><tr><th scope="col">Komponen</th>@foreach ($persediaan['golongan'] as $g)<th scope="col" class="angka">{{ $g }}</th>@endforeach<th scope="col" class="angka">Jumlah</th><th scope="col" class="angka">Golongan rendah</th></tr></thead>
                        <tbody>
                        @foreach ($persediaan['komponen'] as $kode => $k)
                            <tr>
                                <th scope="row"><abbr title="{{ $k['nama'] }}">{{ $kode }}</abbr></th>
                                @foreach ($persediaan['golongan'] as $g)
                                    @php $sel = $k['sel'][$g] ?? null; @endphp
                                    <td class="angka">
                                        @if (! $sel) -
                                        @elseif ($sel['rendah'])<span class="stok-rendah" title="Persediaan rendah, batas minimum {{ $sel['minimum'] }}">{{ $sel['stok'] }}</span>
                                        @elseif ($sel['rendah'] === null)<span class="stok-tanpa-ambang" title="{{ $tanpaAmbangTeks }}, tidak dinilai rendah">{{ $sel['stok'] }}</span>
                                        @else{{ $sel['stok'] }}
                                        @endif
                                    </td>
                                @endforeach
                                <td class="angka"><strong>{{ $nf($k['total']) }}</strong></td>
                                <td class="angka">{{ $k['rendah'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                    <p class="analisis-catatan legenda-stok"><span class="stok-rendah">Merah</span> persediaan rendah. <span class="stok-tanpa-ambang">Garis titik</span> {{ lcfirst($tanpaAmbangTeks) }}.@if ($rekonstruksi) Angka dihitung ulang dari riwayat unit darah.@endif</p>
                </article>

                @if ($persediaanBulanan)
                    @php $W = 520; $H = 180; $kiri = 4; $bawah = 24; $lebarP = ($W - $kiri) / 12; $lb = min(28, $lebarP - 10); @endphp
                    <h3 class="judul-kelompok">Persediaan per bulan, tahun {{ substr($tanggalPersediaan, 0, 4) }}</h3>
                    <div class="panel-grid">
                        @foreach (array_keys(reset($persediaanBulanan)['stok']) as $kode)
                            @php $maks = max(1, collect($persediaanBulanan)->max(fn ($b) => $b['stok'][$kode])); $y = fn ($n) => $H - $bawah - ($n / $maks) * ($H - $bawah - 22); @endphp
                            <article class="panel">
                                <h4>{{ $kode }} <span class="lingkup">{{ $persediaan['komponen'][$kode]['nama'] ?? '' }}</span></h4>
                                <div class="viz-scroll viz-kecil">
                                <svg viewBox="0 0 {{ $W }} {{ $H }}" width="100%" role="img" aria-label="Grafik batang persediaan {{ $kode }} per bulan, angka tertulis di atas setiap batang">
                                    <line x1="{{ $kiri }}" x2="{{ $W }}" y1="{{ $H - $bawah }}" y2="{{ $H - $bawah }}" stroke="var(--grid)"/>
                                    @foreach ($persediaanBulanan as $bulan => $b)
                                        @php $n = $b['stok'][$kode]; $cx = $kiri + ($bulan - 0.5) * $lebarP; @endphp
                                        @if ($n > 0)<rect x="{{ $cx - $lb / 2 }}" y="{{ $y($n) }}" width="{{ $lb }}" height="{{ $H - $bawah - $y($n) }}" rx="3" fill="var(--series-1)"><title>{{ $namaBulan[$bulan - 1] }}: {{ $kode }} {{ $n }} unit</title></rect>@endif
                                        <text x="{{ $cx }}" y="{{ $y($n) - 5 }}" text-anchor="middle">{{ $nf($n) }}</text>
                                        <text x="{{ $cx }}" y="{{ $H - 6 }}" text-anchor="middle">{{ $namaBulan[$bulan - 1] }}</text>
                                    @endforeach
                                </svg>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif

                {{-- D11 (TR 28-29): roll-up F3 harian ke tahunan. Sel = jumlah hari stok <= jumlah minimum (cukup untuk 3 hari atau kurang) --}}
                @if ($seringRendah && $seringRendah['baris'])
                    @php
                        $d11 = collect($seringRendah['baris'])->keyBy(fn ($b) => $b['komponen'].' '.$b['golongan']);
                        $d11Hari = $d11->max('hari');
                        $d11Kunci = $d11->keys()->merge($seringRendah['tanpa_ambang']);
                        $d11Komponen = $d11Kunci->map(fn ($k) => strtok($k, ' '))->unique()->sort()->values();
                        $d11Golongan = collect(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])->filter(fn ($g) => $d11Kunci->contains(fn ($k) => str_ends_with($k, ' '.$g)))->values();
                    @endphp
                    <article class="panel panel-atas">
                        <h3>Darah yang paling sering hampir habis, tahun {{ $seringRendah['tahun'] }}</h3>
                        <p class="analisis-catatan">Angka adalah jumlah hari stok hanya cukup untuk 3 hari atau kurang, dari {{ $nf($d11Hari) }} hari tercatat.</p>
                        <div class="table-container"><table class="data-table matriks-hari" aria-label="Jumlah hari stok hampir habis per komponen dan golongan darah">
                            <thead><tr><th scope="col">Komponen</th>@foreach ($d11Golongan as $g)<th scope="col" class="angka">{{ $g }}</th>@endforeach</tr></thead>
                            <tbody>
                            @foreach ($d11Komponen as $kode)
                                <tr>
                                    <th scope="row">{{ $kode }}</th>
                                    @foreach ($d11Golongan as $g)
                                        @php $b = $d11->get($kode.' '.$g); $t = $b ? $b['rendah'] / max(1, $b['hari']) : 0; @endphp
                                        @if ($b)
                                            <td style="--t: {{ round($t, 3) }}" @class(['angka', 'sel-gelap' => $t >= 0.6])>{{ $nf($b['rendah']) }}</td>
                                        @elseif (in_array($kode.' '.$g, $seringRendah['tanpa_ambang'], true))
                                            <td class="angka sel-kosong">–</td>
                                        @else
                                            <td></td>
                                        @endif
                                    @endforeach
                                </tr>
                            @endforeach
                            </tbody>
                        </table></div>
                        @if ($seringRendah['tanpa_ambang'])<p class="analisis-catatan">– {{ lcfirst($tanpaAmbangTeks) }}.</p>@endif
                    </article>
                @endif
            @endif
        </section>

        {{-- Catatan metode dan sumber aturan, dipindah dari bawah grafik (revisi UI 8 Des 2026) --}}
        <details class="catatan-data">
            <summary>Catatan data dan sumber aturan</summary>
            <div class="catatan-isi">
                <h3>Pelayanan donor</h3>
                <ul>
                    <li>Pendaftaran dikelompokkan menurut tanggal jadwal donor. Persentase tahapan dihitung terhadap total pendaftaran.</li>
                    <li>Seleksi adalah satu tahap: kuesioner, wawancara, dan pemeriksaan tekanan darah, denyut nadi, serta Hb (Permenkes 91/2015 hlm. 53). Satu pendaftaran dapat ditunda karena lebih dari satu penyebab.</li>
                    <li>Periode sesudah tanggal pembaruan hanya berisi pendaftaran untuk jadwal yang akan datang. Angka 0 berarti tidak ada pendaftaran pada periode itu.</li>
                    <li>Setiap pendonor dihitung sekali menurut jumlah donor berhasil. Batas donor darah lengkap: paling banyak 6 kali setahun untuk laki-laki dan 4 kali setahun untuk perempuan, dengan jarak 2 bulan (Permenkes 91/2015 hlm. 64).</li>
                    <li>Kelompok umur lima tahunan mengikuti penyajian penduduk BPS. Kelompok umur bertanda * memerlukan pertimbangan medis khusus untuk pendonor baru lebih dari 60 tahun dan pendonor ulang lebih dari 65 tahun (Permenkes 91/2015 hlm. 56). Umur dihitung pada tanggal jadwal, sehingga satu pendonor dapat tercatat di dua kelompok umur.</li>
                </ul>
                <h3>Unit darah</h3>
                <ul>
                    <li>Unit dikelompokkan menurut tanggal pembuatan. Status dinilai pada tanggal data diperbarui.</li>
                    <li>Unit baru boleh didistribusikan sesudah lulus pelulusan, yaitu golongan darah ABO dan Rhesus sudah dikonfirmasi dan hasil uji saring IMLTD non reaktif (Permenkes 91/2015 hlm. 36). Kedaluwarsa berarti unit belum didistribusikan sampai melewati tanggal kedaluwarsa.</li>
                    <li>Satu pendonor dihitung sekali per golongan walaupun menyumbang lebih dari sekali.</li>
                    @if (! empty($unitDarah['nama']))
                        <li>{{ collect($unitDarah['nama'])->map(fn ($nama, $kode) => $kode.' = '.$nama)->implode(', ') }}.</li>
                    @endif
                </ul>
                <h3>Domisili dan persediaan</h3>
                <ul>
                    <li>Domisili adalah alamat yang tercatat saat pendaftaran jadwal donor. Angka menggambarkan pendonor yang dilayani UDD, bukan tingkat partisipasi penduduk.</li>
                    <li>Persediaan per bulan adalah persediaan pada tanggal terakhir yang memiliki data di bulan itu. Persediaan harian tidak dijumlahkan. Bulan tanpa data bernilai 0.</li>
                    @if ($seringRendah && ($seringRendah['baris'] || $seringRendah['tanpa_ambang']))
                        <li>Persediaan dihitung rendah bila sama dengan atau kurang dari jumlah minimum, aturan yang sama dengan halaman persediaan rendah petugas.
                            @if ($seringRendah['minimum_terkecil'] !== null)
                                Jumlah minimum tahun ini {{ $seringRendah['minimum_terkecil'] === $seringRendah['minimum_terbesar'] ? $seringRendah['minimum_terkecil'] : $seringRendah['minimum_terkecil'].' sampai '.$seringRendah['minimum_terbesar'] }} unit, dihitung dari rerata distribusi harian dikali 3 hari (Permenkes 91/2015 hlm. 191-192).
                            @endif
                            @if ($seringRendah['tanpa_ambang'])
                                {{ $tanpaAmbangTeks }}: {{ implode(', ', $seringRendah['tanpa_ambang']) }}.
                            @endif
                        </li>
                    @endif
                    @if ($dataSintetis)
                        <li>Volume data sintetis kecil, sehingga komponen dan golongan yang jarang dibuat hampir selalu tercatat rendah.</li>
                    @endif
                </ul>
            </div>
        </details>
    @endif
</div>
@endsection
