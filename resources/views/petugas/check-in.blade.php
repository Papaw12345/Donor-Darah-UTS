@extends('layouts.app')

@section('title', 'Check-in Pendonor | Donor Darah UDD')

@section('content')
    <div class="container page-shell page-shell-narrow">
        <header class="page-header">
            <div class="page-header-main"><h1 class="page-title">Check-in Pendonor</h1></div>
        </header>

        @include('partials.alerts')
        @if ($lookupError !== null)<div class="alert alert-error" role="alert">{{ $lookupError }}</div>@endif

        {{-- Pencarian kode --}}
        <section class="page-section" aria-labelledby="pencarian-kode">
            <h2 class="section-title" id="pencarian-kode">Cari Kunjungan Donor</h2>
            <form class="form-panel" method="GET" action="{{ route('petugas.check-in.index') }}">
                <div class="form-field"><label for="kode_checkin">Kode check-in</label><input id="kode_checkin" name="kode_checkin" type="text" value="{{ $normalizedCode ?? '' }}" autocomplete="off" required>@if ($errors->has('kode_checkin'))<p class="form-hint" role="alert">{{ $errors->first('kode_checkin') }}</p>@endif</div>
                <div class="form-actions"><button class="button button-primary" type="submit">Cari Kunjungan Donor</button></div>
            </form>
        </section>

        @if ($pemesanan !== null)
            {{-- Data kunjungan --}}
            <section class="page-section" aria-labelledby="hasil-lookup">
                <h2 class="section-title" id="hasil-lookup">Data Kunjungan</h2>
                <dl class="identity-panel identity-grid">
                    <div class="identity-item"><dt>Nama Pendonor</dt><dd>{{ $pemesanan->pendonor->nama_lengkap }}</dd></div>
                    <div class="identity-item"><dt>Nomor Donor</dt><dd>{{ $pemesanan->pendonor->nomor_donor ?? 'Belum tersedia' }}</dd></div>
                    <div class="identity-item"><dt>Tanggal Jadwal</dt><dd>{{ $pemesanan->jadwalPelayanan->tanggal->toDateString() }}</dd></div>
                    <div class="identity-item"><dt>Waktu Jadwal</dt><dd>{{ $pemesanan->jadwalPelayanan->jam_mulai }} - {{ $pemesanan->jadwalPelayanan->jam_selesai }}</dd></div>
                    <div class="identity-item"><dt>Status Jadwal</dt><dd><span class="status-badge status-neutral">{{ ['DIBUKA' => 'Dibuka', 'DITUTUP' => 'Ditutup', 'DIBATALKAN' => 'Dibatalkan'][$pemesanan->jadwalPelayanan->status_jadwal] ?? $pemesanan->jadwalPelayanan->status_jadwal }}</span></dd></div>
                    <div class="identity-item"><dt>Status Kunjungan</dt><dd><span class="status-badge {{ $pemesanan->status_pemesanan === 'CHECK_IN' ? 'status-success' : 'status-warning' }}">{{ ['TERJADWAL' => 'Terjadwal', 'CHECK_IN' => 'Check-in', 'SELESAI' => 'Selesai', 'DIBATALKAN' => 'Dibatalkan', 'TIDAK_HADIR' => 'Tidak Hadir', 'DIHENTIKAN_PRASELEKSI' => 'Dihentikan pada Praseleksi'][$pemesanan->status_pemesanan] ?? $pemesanan->status_pemesanan }}</span></dd></div>
                    <div class="identity-item"><dt>Kode Check-in</dt><dd class="code-value">{{ $pemesanan->kode_checkin }}</dd></div>
                    <div class="identity-item"><dt>Kuesioner Pra-Donor</dt><dd>{{ $pemesanan->kuesionerPradonasi !== null ? 'Tersedia' : 'Belum tersedia' }}</dd></div>
                </dl>
                <div class="action-panel">
                    <div>@if (!$canCheckIn)<p class="section-description" role="status">{{ $eligibilityMessage }}</p>@else<p class="section-description">Data memenuhi syarat untuk dikonfirmasi pada tahap check-in.</p>@endif</div>
                    <div class="action-group">
                        @if ($canCheckIn)<form class="inline-form" method="POST" action="{{ route('petugas.check-in.store') }}">@csrf<input type="hidden" name="kode_checkin" value="{{ $normalizedCode }}"><button class="button button-primary" type="submit">Konfirmasi Check-in</button></form>@endif
                        @if ($pemesanan->status_pemesanan === 'CHECK_IN' && $pemesanan->waktu_checkin !== null && $pemesanan->kuesionerPradonasi !== null)<a class="button button-secondary" href="{{ route('petugas.kuesioner.show', $pemesanan) }}">Lihat Kuesioner</a>@endif
                    </div>
                </div>
            </section>
        @endif

        @if ($pemesananTidakHadir->isNotEmpty())
            <section class="page-section" aria-labelledby="pemesanan-tidak-hadir">
                <h2 class="section-title" id="pemesanan-tidak-hadir">Pendonor Belum Check-in Setelah Jadwal Selesai</h2>
                <div class="table-container">
                    <table class="data-table">
                        <thead><tr><th scope="col">Pendonor</th><th scope="col">Tanggal Jadwal</th><th scope="col">Jam Selesai</th><th scope="col">Aksi</th></tr></thead>
                        <tbody>
                            @foreach ($pemesananTidakHadir as $item)
                                <tr>
                                    <td>{{ $item->pendonor->nama_lengkap }}</td>
                                    <td>{{ $item->jadwalPelayanan->tanggal->format('d-m-Y') }}</td>
                                    <td>{{ substr($item->jadwalPelayanan->jam_selesai, 0, 5) }}</td>
                                    <td><form class="inline-form" method="POST" action="{{ route('petugas.pemesanan.tidak-hadir', $item) }}">@csrf @method('PATCH')<button class="button button-secondary button-small" type="submit">Tandai Tidak Hadir</button></form></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
@endsection
