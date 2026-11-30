@extends('layouts.app')

@section('title', 'Analisis Donor | Donor Darah UDD')

@php
    $nf = fn ($n) => $n === null ? 'Belum ada data' : number_format($n, 0, ',', '.');
    $persen = fn ($n, $d) => $d > 0 ? number_format($n / $d * 100, 1, ',', '.').'%' : '-';
    $q = fn (array $ubah) => route('admin.analitik', array_filter(array_merge($filter, $ubah), fn ($x) => $x !== null && $x !== ''));
    $periodeTeks = $filter['tahun'] ? 'tahun '.$filter['tahun'] : 'seluruh periode data';
@endphp

@section('content')
<style>
    .viz-root { --series-1:#2a78d6; --series-2:#eb6834; --grid:#e5d9da; --ink-2:#6e6264; }
    .viz-root svg text { fill: var(--ink-2); font-size: 11px; }
    .viz-legend { display:flex; flex-wrap:wrap; gap:1rem; font-size:.85rem; color:var(--ink-2); margin:.25rem 0 .5rem; }
    .viz-legend span::before { content:""; display:inline-block; width:10px; height:10px; border-radius:2px; margin-right:.35rem; background:var(--c); }
    .analisis-filter { display:flex; flex-wrap:wrap; gap:.75rem; align-items:flex-end; }
    .analisis-catatan { font-size:.85rem; color:var(--ink-2); margin-top:.5rem; }
    .jalur-wilayah { margin:.25rem 0 .75rem; font-size:.9rem; }
    .jalur-wilayah a { margin-right:.2rem; }
    .viz-scroll { overflow-x:auto; }
    .viz-scroll svg { min-width:560px; }
    .analisis-meta { margin:.35rem 0 0; font-size:.9rem; color:var(--ink-2); }
    .viz-root .page-section { margin-top:2.5rem; padding-top:1.75rem; border-top:1px solid var(--grid); }
    .viz-root .page-section:first-of-type { border-top:0; padding-top:0; }
    .viz-root h3.section-title { font-size:1.05rem; margin:1.5rem 0 .5rem; }
    .viz-root .summary-label { font-size:.85rem; line-height:1.35; }
    .viz-root .data-table th, .viz-root .data-table td { vertical-align:middle; }
    .viz-root .data-table .angka { text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap; }
    .viz-root .data-table thead th.angka { white-space:normal; }
    .tabel-persediaan th, .tabel-persediaan td { white-space:nowrap; }
    .tabel-persediaan .status-badge { white-space:nowrap; }
    .viz-root .data-table td.aksi { white-space:nowrap; }
    .tabel-persediaan abbr { text-decoration:none; font-weight:700; cursor:help; }
    .stok-tanpa-ambang { color:var(--ink-2); border-bottom:1px dotted var(--ink-2); cursor:help; }
    @media (max-width:1100px) { .viz-root .admin-summary { grid-template-columns:repeat(2, minmax(0, 1fr)); } }
</style>
<div class="container page-shell viz-root">
    <header class="page-header">
        <div class="page-header-main">
            <h1 class="page-title">Analisis Donor</h1>
            @if ($tersedia ?? false)
                <p class="analisis-meta">@if ($dataSintetis)Data sintetis · @endif{{ $etl ? 'Diperbarui '.\Carbon\Carbon::parse($etl->selesai)->locale('id')->translatedFormat('j F Y, H.i').' WIB' : 'Belum pernah diperbarui' }}</p>
            @endif
        </div>
    </header>

    @include('partials.alerts')

    @if (! $tersedia)
        <div class="alert alert-error" role="alert">
            <strong>Data analisis sedang tidak dapat dibaca.</strong>
            Halaman pelayanan lain (jadwal, check-in, seleksi, penyumbangan, dan persediaan) tetap dapat digunakan seperti biasa.
            Coba buka kembali halaman ini setelah layanan data analisis aktif.
        </div>
    @else
        <section class="page-section" aria-labelledby="filter">
            <h2 class="section-title" id="filter">Pilih Periode dan Golongan Darah</h2>
            <form class="analisis-filter" method="GET" action="{{ route('admin.analitik') }}">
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
            <p class="analisis-catatan">Tahun berlaku untuk Pelayanan Donor dan Penyumbangan Darah. Golongan darah berlaku untuk Penyumbangan Darah dan Persediaan Darah. Sebaran domisili selalu memakai seluruh periode data.</p>
        </section>

        {{-- Kelompok 1: pelayanan donor (fakta pelayanan, tanggal jadwal) --}}
        <section class="page-section" aria-labelledby="pelayanan">
            <h2 class="section-title" id="pelayanan">Pelayanan Donor</h2>
            <p class="section-description">Pendaftaran jadwal donor dan tahapan yang dilalui, dikelompokkan menurut tanggal jadwal donor, {{ $periodeTeks }}.</p>
            @if (! $pelayanan)
                <div class="empty-state">Belum ada data pelayanan untuk periode ini.</div>
            @else
                <dl class="dashboard-summary admin-summary">
                    <div class="dashboard-summary-item"><dt class="summary-label">Jumlah pendaftaran jadwal donor</dt><dd class="summary-value">{{ $nf($pelayanan['pendaftaran']) }}</dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Jumlah pendonor yang mendaftar jadwal (orang)</dt><dd class="summary-value">{{ $nf($pelayanan['pendonor_unik']) }}</dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Tingkat kehadiran pendonor (check-in)</dt><dd class="summary-value">{{ $persen($pelayanan['hadir'], $pelayanan['pendaftaran']) }}</dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Tingkat pendaftaran yang berakhir dengan donor berhasil</dt><dd class="summary-value">{{ $persen($pelayanan['berhasil'], $pelayanan['pendaftaran']) }}</dd></div>
                </dl>

                @php
                    $tahap = [['Pendaftaran jadwal donor', $pelayanan['pendaftaran']], ['Kehadiran pendonor (check-in)', $pelayanan['hadir']],
                        ['Menjalani seleksi', $pelayanan['diseleksi']], ['Lolos seleksi', $pelayanan['layak']], ['Donor berhasil', $pelayanan['berhasil']]];
                    $maksT = max(1, $pelayanan['pendaftaran']);
                @endphp
                <h3 class="section-title">Tahapan pelayanan</h3>
                <div class="viz-scroll">
                <svg viewBox="0 0 720 {{ count($tahap) * 30 + 6 }}" width="100%" role="img" aria-label="Grafik tahapan pelayanan dari pendaftaran jadwal sampai donor berhasil; angka tertulis di setiap batang">
                    @foreach ($tahap as $i => [$nama, $nilai])
                        @php $lebar = $nilai / $maksT * 420; @endphp
                        <text x="170" y="{{ $i * 30 + 20 }}" text-anchor="end">{{ $nama }}</text>
                        <rect x="178" y="{{ $i * 30 + 6 }}" width="{{ max(1, $lebar) }}" height="18" rx="2" fill="var(--series-1)"><title>{{ $nama }}: {{ $nf($nilai) }} pendaftaran ({{ $persen($nilai, $pelayanan['pendaftaran']) }})</title></rect>
                        <text x="{{ 184 + $lebar }}" y="{{ $i * 30 + 20 }}">{{ $nf($nilai) }} ({{ $persen($nilai, $pelayanan['pendaftaran']) }})</text>
                    @endforeach
                </svg>
                </div>

                <h3 class="section-title">Hasil akhir pendaftaran</h3>
                <div class="table-container"><table class="data-table table-compact">
                    <thead><tr><th scope="col">Hasil</th><th scope="col" class="angka">Jumlah pendaftaran</th><th scope="col" class="angka">Persentase</th></tr></thead>
                    <tbody>
                    @foreach ([['Donor berhasil', $pelayanan['berhasil']], ['Donor gagal saat pengambilan', $pelayanan['gagal']],
                        ['Tidak lolos seleksi (ditunda atau ditolak)', $pelayanan['diseleksi'] - $pelayanan['layak']],
                        ['Dihentikan pada praseleksi kuesioner', $pelayanan['dihentikan']], ['Tidak hadir', $pelayanan['tidak_hadir']],
                        ['Dibatalkan', $pelayanan['dibatalkan']], ['Masih terjadwal (jadwal belum selesai)', $pelayanan['terbuka']]] as [$nama, $nilai])
                        <tr><td>{{ $nama }}</td><td class="angka">{{ $nf($nilai) }}</td><td class="angka">{{ $persen($nilai, $pelayanan['pendaftaran']) }}</td></tr>
                    @endforeach
                    <tr><th scope="row">Total pendaftaran</th><th class="angka">{{ $nf($pelayanan['pendaftaran']) }}</th><th class="angka">100,0%</th></tr>
                    </tbody>
                </table></div>
            @endif

            @if ($trenPelayanan)
                @php
                    $maks = max(1, collect($trenPelayanan)->max(fn ($b) => max($b['pendaftaran'] ?? 0, $b['hadir'] ?? 0)));
                    $W = 720; $H = 210; $kiri = 36; $bawah = 34; $lebarP = ($W - $kiri) / count($trenPelayanan); $lb = min(18, ($lebarP - 10) / 2);
                    $y = fn ($n) => $H - $bawah - ($n / $maks) * ($H - $bawah - 10);
                @endphp
                <h3 class="section-title">Tren pendaftaran dan kehadiran {{ $filter['tahun'] ? 'per bulan, tahun '.$filter['tahun'] : 'per tahun' }}</h3>
                <div class="viz-legend"><span style="--c:var(--series-1)">Pendaftaran jadwal donor</span><span style="--c:var(--series-2)">Kehadiran pendonor (check-in)</span></div>
                <div class="viz-scroll">
                <svg viewBox="0 0 {{ $W }} {{ $H }}" width="100%" role="img" aria-label="Grafik batang tren pendaftaran jadwal donor dan kehadiran; angka lengkap pada tabel di bawahnya">
                    <line x1="{{ $kiri }}" x2="{{ $W }}" y1="{{ $H - $bawah }}" y2="{{ $H - $bawah }}" stroke="var(--grid)"/>
                    <text x="{{ $kiri - 6 }}" y="{{ $y($maks) + 4 }}" text-anchor="end">{{ $maks }}</text>
                    <text x="{{ $kiri - 6 }}" y="{{ $H - $bawah + 4 }}" text-anchor="end">0</text>
                    @foreach ($trenPelayanan as $i => $b)
                        @php $x0 = $kiri + $i * $lebarP + ($lebarP - 2 * $lb - 2) / 2; $redup = $b['status'] === 'akan_datang' ? '0.45' : '1'; @endphp
                        @foreach ([['pendaftaran', 'series-1', 'Pendaftaran jadwal donor'], ['hadir', 'series-2', 'Kehadiran pendonor']] as $j => [$k, $warna, $nama])
                            @if ($b[$k])
                                <rect x="{{ $x0 + $j * ($lb + 2) }}" y="{{ $y($b[$k]) }}" width="{{ $lb }}" height="{{ $H - $bawah - $y($b[$k]) }}" rx="2" fill="var(--{{ $warna }})" fill-opacity="{{ $redup }}"><title>{{ $b['label'] }}{{ $filter['tahun'] ? ' '.$filter['tahun'] : '' }}: {{ $nama }} {{ $b[$k] }}{{ $b['status'] === 'akan_datang' ? ' (jadwal mendatang)' : '' }}</title></rect>
                            @endif
                        @endforeach
                        <text x="{{ $kiri + ($i + 0.5) * $lebarP }}" y="{{ $H - 20 }}" text-anchor="middle">{{ $b['label'] }}</text>
                        @if ($b['status'] !== 'lengkap')
                            <text x="{{ $kiri + ($i + 0.5) * $lebarP }}" y="{{ $H - 6 }}" text-anchor="middle">{{ $b['status'] === 'berjalan' ? 'berjalan' : 'mendatang' }}</text>
                        @endif
                    @endforeach
                </svg>
                </div>
                <details>
                    <summary>Tabel tren pelayanan</summary>
                    <div class="table-container"><table class="data-table table-compact">
                        <thead><tr><th scope="col">Periode</th><th scope="col">Jumlah pendaftaran jadwal donor</th><th scope="col">Kehadiran pendonor (check-in)</th><th scope="col">Keterangan</th></tr></thead>
                        <tbody>@foreach ($trenPelayanan as $b)<tr><td>{{ $b['label'] }}</td><td>{{ $nf($b['pendaftaran']) }}</td><td>{{ $nf($b['hadir']) }}</td><td>{{ ['lengkap' => '', 'berjalan' => 'Periode berjalan, data belum lengkap', 'akan_datang' => 'Jadwal mendatang, kehadiran belum terjadi'][$b['status']] }}</td></tr>@endforeach</tbody>
                    </table></div>
                </details>
                <p class="analisis-catatan">Periode setelah tanggal pembaruan data hanya berisi pendaftaran untuk jadwal yang akan datang. Angka 0 berarti tidak ada pendaftaran pada periode tersebut.</p>
            @endif
        </section>

        {{-- Kelompok 3: penyumbangan (fakta penyumbangan, tanggal pengambilan) --}}
        <section class="page-section" aria-labelledby="penyumbangan">
            <h2 class="section-title" id="penyumbangan">Penyumbangan Darah</h2>
            <p class="section-description">Pengambilan darah yang tercatat, dikelompokkan menurut tanggal pengambilan, {{ $periodeTeks }}{{ $filter['abo'] ? ', golongan darah '.$filter['abo'] : '' }}.</p>
            @if (! $penyumbangan)
                <div class="empty-state">Belum ada data penyumbangan untuk pilihan ini.</div>
            @else
                <dl class="dashboard-summary admin-summary">
                    <div class="dashboard-summary-item"><dt class="summary-label">Jumlah donor berhasil</dt><dd class="summary-value">{{ $nf($penyumbangan['berhasil']) }}</dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Jumlah pendonor yang berhasil mendonor (orang)</dt><dd class="summary-value">{{ $nf($penyumbangan['pendonor_unik_berhasil']) }}</dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Total volume darah dari donor berhasil (mL)</dt><dd class="summary-value">{{ $nf($penyumbangan['volume']) }}</dd></div>
                    <div class="dashboard-summary-item"><dt class="summary-label">Jumlah donor gagal saat pengambilan</dt><dd class="summary-value">{{ $nf($penyumbangan['gagal']) }}</dd></div>
                </dl>
                <p class="analisis-catatan">Jumlah donor berhasil menghitung kejadian penyumbangan; satu pendonor dapat berhasil lebih dari sekali dalam periode yang sama.</p>
            @endif

            @if ($trenPenyumbangan && $penyumbangan)
                @php
                    $maks4 = max(1, collect($trenPenyumbangan)->max('berhasil'));
                    $W = 720; $H = 190; $kiri = 36; $bawah = 34; $lebarP = ($W - $kiri) / count($trenPenyumbangan); $lb = min(30, $lebarP - 10);
                    $y4 = fn ($n) => $H - $bawah - ($n / $maks4) * ($H - $bawah - 10);
                @endphp
                <h3 class="section-title">Tren donor berhasil {{ $filter['tahun'] ? 'per bulan, tahun '.$filter['tahun'] : 'per tahun' }}</h3>
                <div class="viz-scroll">
                <svg viewBox="0 0 {{ $W }} {{ $H }}" width="100%" role="img" aria-label="Grafik batang tren jumlah donor berhasil menurut tanggal pengambilan; angka lengkap pada tabel di bawahnya">
                    <line x1="{{ $kiri }}" x2="{{ $W }}" y1="{{ $H - $bawah }}" y2="{{ $H - $bawah }}" stroke="var(--grid)"/>
                    <text x="{{ $kiri - 6 }}" y="{{ $y4($maks4) + 4 }}" text-anchor="end">{{ $maks4 }}</text>
                    <text x="{{ $kiri - 6 }}" y="{{ $H - $bawah + 4 }}" text-anchor="end">0</text>
                    @foreach ($trenPenyumbangan as $i => $b)
                        @if ($b['berhasil'])
                            <rect x="{{ $kiri + $i * $lebarP + ($lebarP - $lb) / 2 }}" y="{{ $y4($b['berhasil']) }}" width="{{ $lb }}" height="{{ $H - $bawah - $y4($b['berhasil']) }}" rx="2" fill="var(--series-1)"><title>{{ $b['label'] }}{{ $filter['tahun'] ? ' '.$filter['tahun'] : '' }}: {{ $b['berhasil'] }} donor berhasil</title></rect>
                        @endif
                        <text x="{{ $kiri + ($i + 0.5) * $lebarP }}" y="{{ $H - 20 }}" text-anchor="middle">{{ $b['label'] }}</text>
                        @if ($b['berhasil'] === null)
                            <text x="{{ $kiri + ($i + 0.5) * $lebarP }}" y="{{ $H - 6 }}" text-anchor="middle">belum ada</text>
                        @elseif ($b['status'] === 'berjalan')
                            <text x="{{ $kiri + ($i + 0.5) * $lebarP }}" y="{{ $H - 6 }}" text-anchor="middle">berjalan</text>
                        @endif
                    @endforeach
                </svg>
                </div>
                <details>
                    <summary>Tabel tren donor berhasil</summary>
                    <div class="table-container"><table class="data-table table-compact">
                        <thead><tr><th scope="col">Periode</th><th scope="col">Jumlah donor berhasil</th></tr></thead>
                        <tbody>@foreach ($trenPenyumbangan as $b)<tr><td>{{ $b['label'] }}</td><td>{{ $nf($b['berhasil']) }}</td></tr>@endforeach</tbody>
                    </table></div>
                </details>
            @endif

            @if ($golongan)
                @php $maksG = max(1, collect($golongan)->max('berhasil')); @endphp
                <h3 class="section-title">Donor berhasil menurut golongan darah</h3>
                <div class="viz-scroll">
                <svg viewBox="0 0 720 {{ count($golongan) * 26 + 6 }}" width="100%" role="img" aria-label="Grafik batang jumlah donor berhasil per golongan darah; angka tertulis di setiap batang">
                    @foreach ($golongan as $i => $g)
                        @php $lebar = ($g['berhasil'] / $maksG) * 520; @endphp
                        <text x="40" y="{{ $i * 26 + 18 }}" text-anchor="end">{{ $g['label'] }}</text>
                        <rect x="48" y="{{ $i * 26 + 5 }}" width="{{ max(1, $lebar) }}" height="16" rx="2" fill="var(--series-1)"><title>Golongan {{ $g['label'] }}: {{ $nf($g['berhasil']) }} donor berhasil, {{ $nf($g['volume']) }} mL, {{ $nf($g['pendonor_unik']) }} pendonor</title></rect>
                        <text x="{{ 54 + $lebar }}" y="{{ $i * 26 + 18 }}">{{ $nf($g['berhasil']) }}</text>
                    @endforeach
                </svg>
                </div>
            @endif
        </section>

        {{-- Kelompok 2: domisili (fakta pelayanan, snapshot domisili saat mendaftar, seluruh periode) --}}
        @php
            $labelCakupan = ['KOTA_FOKUS' => ($kotaFokus ?? 'Kota fokus').' (kota fokus)', 'LUAR_KOTA_FOKUS' => 'Luar '.($kotaFokus ?? 'kota fokus'),
                'BELUM_TERPETAKAN' => 'Domisili belum terpetakan'];
            $namaTingkat = ['cakupan' => 'Cakupan wilayah', 'kota' => 'Kabupaten/Kota', 'kecamatan' => 'Kecamatan', 'kelurahan' => 'Kelurahan'];
        @endphp
        <section class="page-section" aria-labelledby="domisili">
            <h2 class="section-title" id="domisili">Sebaran Pendonor Berdasarkan Domisili</h2>
            <p class="section-description">Domisili yang tercatat saat pendaftaran jadwal donor, seluruh periode data. Pilih "Lihat rincian" untuk turun dari cakupan ke kabupaten/kota, kecamatan, lalu kelurahan.</p>
            <nav class="jalur-wilayah" aria-label="Tingkat wilayah">
                @foreach ($jalurWilayah as $i => [$label, $lv, $kd])
                    @if ($i < count($jalurWilayah) - 1)
                        <a href="{{ $q(['level' => $lv, 'induk' => $kd]) }}">{{ $labelCakupan[$label] ?? $label }}</a> &rsaquo;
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
                    <thead><tr><th scope="col">{{ $namaTingkat[$filter['level']] }}</th><th scope="col" class="angka">Pendaftaran jadwal donor</th><th scope="col" class="angka">Pendonor yang mendaftar (orang)</th><th scope="col" class="angka">Pendaftaran berakhir donor berhasil</th><th scope="col">Rincian</th></tr></thead>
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
                    @unless ($rincianLengkap)Wilayah dengan kurang dari {{ $ambangPrivasi }} pendonor digabung bersama wilayah lain agar data pendonor tidak dapat dikenali. @endunless
                    Jumlah pendonor tiap baris tidak dijumlahkan karena satu pendonor dapat mendaftar dengan domisili berbeda. Angka ini menggambarkan pendonor yang dilayani UDD, bukan tingkat partisipasi penduduk.
                </p>
            @endif
        </section>

        {{-- Kelompok 4: persediaan (fakta persediaan harian, tidak dijumlah antarhari) --}}
        @php $rekonstruksi = in_array('REKONSTRUKSI_MODEL', $persediaan['dasar'] ?? [], true); @endphp
        <section class="page-section" aria-labelledby="persediaan">
            <h2 class="section-title" id="persediaan">Persediaan Darah Berdasarkan Riwayat Unit</h2>
            <p class="section-description">Jumlah persediaan per jenis komponen dan golongan darah pada tanggal yang dipilih{{ $filter['abo'] ? ', golongan darah '.$filter['abo'] : '' }}.</p>
            <form class="analisis-filter" method="GET" action="{{ route('admin.analitik') }}">
                @foreach (array_filter($filter) as $k => $val)<input type="hidden" name="{{ $k }}" value="{{ $val }}">@endforeach
                <div class="form-field"><label for="tanggal">Tanggal persediaan</label>
                    <input id="tanggal" type="date" name="tanggal" value="{{ $tanggalPersediaan }}" min="{{ $rentangPersediaan['awal'] }}" max="{{ $rentangPersediaan['akhir'] }}"></div>
                <button class="button button-secondary" type="submit">Lihat</button>
            </form>
            @if ($rentangPersediaan['akhir'])
                <p class="analisis-catatan">Data persediaan tersedia untuk {{ \Carbon\Carbon::parse($rentangPersediaan['awal'])->locale('id')->translatedFormat('j F Y') }} sampai {{ \Carbon\Carbon::parse($rentangPersediaan['akhir'])->locale('id')->translatedFormat('j F Y') }}.</p>
            @endif
            @if (! $rentangPersediaan['akhir'])
                <div class="empty-state">Belum ada data persediaan.</div>
            @elseif (! $persediaan)
                <div class="empty-state">Data persediaan untuk tanggal ini tidak tersedia. Pilih tanggal dalam rentang data di atas.</div>
            @else
                @if ($rekonstruksi)
                    <p><span class="status-badge status-neutral">Dihitung dari riwayat unit darah</span> Jumlah persediaan pada periode ini dihitung ulang dari riwayat unit darah. Data ini bukan hasil pencatatan stok harian secara langsung.</p>
                @endif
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
                                    @elseif ($sel['rendah'])<span class="status-badge status-danger" title="Batas minimum {{ $sel['minimum'] }}">{{ $sel['stok'] }} rendah</span>
                                    @elseif ($sel['rendah'] === null)<span class="stok-tanpa-ambang" title="Jumlah minimum belum ditetapkan; tidak dinilai rendah">{{ $sel['stok'] }}</span>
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
                <p class="analisis-catatan">
                    {{ collect($persediaan['komponen'])->map(fn ($k, $kode) => $kode.' = '.$k['nama'])->implode(' · ') }}.
                    Rendah berarti persediaan berada pada atau di bawah jumlah minimum. Angka bergaris titik: jumlah minimum belum ditetapkan, sehingga tidak dinilai rendah.
                </p>

                @if ($persediaanAkhirBulan)
                    <h3 class="section-title">Persediaan pada tanggal data terakhir setiap bulan, tahun {{ substr($tanggalPersediaan, 0, 4) }}</h3>
                    <div class="table-container"><table class="data-table table-compact">
                        <thead><tr><th scope="col">Bulan</th><th scope="col">Tanggal data terakhir</th>@foreach (array_keys($persediaan['komponen']) as $kode)<th scope="col" class="angka">{{ $kode }}</th>@endforeach</tr></thead>
                        <tbody>@foreach ($persediaanAkhirBulan as $bulan => $b)<tr><td>{{ $namaBulan[$bulan - 1] }}</td><td>{{ \Carbon\Carbon::parse($b['tanggal'])->format('d-m-Y') }} {{ $b['akhir_bulan_kalender'] ? '(akhir bulan)' : '(bukan akhir bulan; data terakhir yang tersedia)' }}</td>@foreach (array_keys($persediaan['komponen']) as $kode)<td class="angka">{{ $nf($b['stok'][$kode] ?? null) }}</td>@endforeach</tr>@endforeach</tbody>
                    </table></div>
                    <p class="analisis-catatan">Nilai diambil pada tanggal terakhir yang memiliki data di setiap bulan. Untuk bulan yang sedang berjalan atau datanya berhenti sebelum akhir bulan, angka ini adalah persediaan pada tanggal tersebut, bukan saldo akhir bulan kalender. Persediaan harian tidak dijumlahkan menjadi angka bulanan.</p>
                @endif
            @endif
        </section>
    @endif
</div>
@endsection
