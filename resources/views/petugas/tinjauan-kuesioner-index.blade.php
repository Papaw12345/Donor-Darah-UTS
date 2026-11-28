@extends('layouts.app')

@section('title', 'Tinjauan Kuesioner Pra-Donor | Donor Darah UDD')

@section('content')
    <div class="container page-shell">
        <header class="page-header">
            <div class="page-header-main">
                <h1 class="page-title">Tinjauan Kuesioner Pra-Donor</h1>
                <p class="page-description">Kuesioner yang ditahan otomatis menunggu pengkajian Petugas peninjau. Penahanan bukan keputusan medis.</p>
            </div>
        </header>

        @include('partials.alerts')

        @foreach ([
            ['id' => 'antrean-aktif', 'judul' => 'Menunggu Tinjauan', 'deskripsi' => 'Waktu pelayanan belum berakhir. Keputusan Lanjutkan akan menerbitkan kode check-in.', 'data' => $antreanAktif, 'kosong' => 'Tidak ada kuesioner yang menunggu tinjauan.'],
            ['id' => 'antrean-lewat-waktu', 'judul' => 'Lewat Waktu, Belum Ditutup', 'deskripsi' => 'Waktu pelayanan sudah berakhir. Kode check-in tidak dapat diterbitkan; tunda, tolak, atau tutup kasus.', 'data' => $antreanLewatWaktu, 'kosong' => 'Tidak ada kasus lewat waktu yang belum ditutup.'],
        ] as $antrean)
            <section class="page-section" aria-labelledby="{{ $antrean['id'] }}">
                <div class="section-header">
                    <div>
                        <h2 class="section-title" id="{{ $antrean['id'] }}">{{ $antrean['judul'] }}</h2>
                        <p class="section-description">{{ $antrean['deskripsi'] }}</p>
                    </div>
                </div>
                @if ($antrean['data']->isEmpty())
                    <div class="empty-state">{{ $antrean['kosong'] }}</div>
                @else
                    <div class="table-container">
                        <table class="data-table">
                            <thead><tr><th scope="col">Nama Pendonor</th><th scope="col">Nomor Donor</th><th scope="col">Jadwal</th><th scope="col">Waktu Pengisian</th><th scope="col">Butir Ditahan</th><th scope="col">Aksi</th></tr></thead>
                            <tbody>
                                @foreach ($antrean['data'] as $item)
                                    <tr>
                                        <td>{{ $item->pendonor->nama_lengkap }}</td>
                                        <td>{{ $item->pendonor->nomor_donor ?? 'Belum tersedia' }}</td>
                                        <td>{{ $item->jadwalPelayanan->tanggal->format('d-m-Y') }} {{ substr($item->jadwalPelayanan->jam_mulai, 0, 5) }}-{{ substr($item->jadwalPelayanan->jam_selesai, 0, 5) }}</td>
                                        <td>{{ $item->kuesionerPradonasi->waktu_pengisian->format('d-m-Y H:i') }}</td>
                                        <td>{{ $item->jumlah_butir_ditahan }}</td>
                                        <td><a class="button button-secondary button-small" href="{{ route('petugas.tinjauan-kuesioner.show', $item) }}">Tinjau</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endforeach
    </div>
@endsection
