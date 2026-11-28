@extends('layouts.app')

@section('title', 'Tinjau Kuesioner Pra-Donor | Donor Darah UDD')

@section('content')
    @php
        $labelStatus = \App\Support\KuesionerPemicu::STATUS_TINJAUAN;
        $labelKeputusan = ['DILANJUTKAN' => 'Lanjutkan dan terbitkan kode check-in', 'DITUNDA' => 'Tunda', 'DITOLAK' => 'Tolak', 'KEDALUWARSA' => 'Tutup: waktu pelayanan berakhir'];
        $labelHasil = ['MEMICU' => 'Memicu sesuai aturan', 'TIDAK_MEMICU' => 'Tidak memicu', 'TIDAK_DAPAT_DIEVALUASI' => 'Ditahan karena konfigurasi pemicu belum ditetapkan'];
    @endphp
    <div class="container page-shell">
        <header class="page-header">
            <div class="page-header-main">
                <h1 class="page-title">Tinjau Kuesioner Pra-Donor</h1>
                <p class="page-description">Kaji seluruh jawaban dan lakukan klarifikasi secara rahasia bila perlu (Permenkes 91/2015 Lampiran hlm. 53). Sistem tidak memutuskan kelayakan medis.</p>
            </div>
            <a class="button button-secondary" href="{{ route('petugas.tinjauan-kuesioner.index') }}">Kembali ke Antrean</a>
        </header>

        @include('partials.alerts')

        <section class="page-section" aria-labelledby="data-kunjungan">
            <h2 class="section-title" id="data-kunjungan">Data Kunjungan</h2>
            <dl class="identity-panel identity-grid">
                <div class="identity-item"><dt>Nama Pendonor</dt><dd>{{ $pemesanan->pendonor->nama_lengkap }}</dd></div>
                <div class="identity-item"><dt>Nomor Donor</dt><dd>{{ $pemesanan->pendonor->nomor_donor ?? 'Belum tersedia' }}</dd></div>
                <div class="identity-item"><dt>Jadwal</dt><dd>{{ $pemesanan->jadwalPelayanan->tanggal->format('d-m-Y') }} {{ substr($pemesanan->jadwalPelayanan->jam_mulai, 0, 5) }}-{{ substr($pemesanan->jadwalPelayanan->jam_selesai, 0, 5) }}@if ($lewatWaktu) (waktu pelayanan berakhir)@endif</dd></div>
                <div class="identity-item"><dt>Waktu Pengisian</dt><dd>{{ $kuesioner->waktu_pengisian->format('d-m-Y H:i') }}</dd></div>
                <div class="identity-item"><dt>Status Tinjauan</dt><dd><span class="status-badge {{ $kuesioner->status_tinjauan === 'MENUNGGU_TINJAUAN' ? 'status-warning' : 'status-neutral' }}">{{ $labelStatus[$kuesioner->status_tinjauan] ?? $kuesioner->status_tinjauan }}</span></dd></div>
                @if ($kuesioner->waktu_tinjauan !== null)
                    <div class="identity-item"><dt>Peninjau</dt><dd>{{ $kuesioner->petugasPeninjau?->nama_petugas ?? 'Sistem' }}</dd></div>
                    <div class="identity-item"><dt>Waktu Keputusan</dt><dd>{{ $kuesioner->waktu_tinjauan->format('d-m-Y H:i') }}</dd></div>
                    <div class="identity-item"><dt>Alasan</dt><dd>{{ $kuesioner->alasan_tinjauan }}</dd></div>
                @endif
            </dl>
        </section>

        <section class="page-section" aria-labelledby="jawaban-ditinjau">
            <h2 class="section-title" id="jawaban-ditinjau">Jawaban Kuesioner</h2>
            <div class="table-container"><table class="data-table"><thead><tr><th scope="col">Urutan</th><th scope="col">Pertanyaan</th><th scope="col">Kategori</th><th scope="col">Jawaban</th><th scope="col">Evaluasi saat dikirim</th></tr></thead><tbody>
                @foreach ($jawaban as $item)
                    <tr>
                        <td>{{ $item->pertanyaanKuesioner->urutan }}</td>
                        <td>{{ $item->pertanyaanKuesioner->teks_pertanyaan }}</td>
                        <td>{{ $item->pertanyaanKuesioner->kategori ?? '-' }}</td>
                        <td>{{ $item->jawaban }}</td>
                        <td><span class="status-badge {{ $item->hasil_evaluasi_pemicu === 'TIDAK_MEMICU' ? 'status-neutral' : 'status-warning' }}">{{ $labelHasil[$item->hasil_evaluasi_pemicu] ?? 'Belum dievaluasi (data lama)' }}</span></td>
                    </tr>
                @endforeach
            </tbody></table></div>
        </section>

        @if ($dapatDiputuskan)
            <section class="page-section" aria-labelledby="keputusan-tinjauan">
                <h2 class="section-title" id="keputusan-tinjauan">Keputusan Tinjauan</h2>
                <form class="form-panel" method="POST" action="{{ route('petugas.tinjauan-kuesioner.store', $pemesanan) }}">
                    @csrf
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="keputusan">Keputusan</label>
                            <select id="keputusan" name="keputusan" required>
                                <option value="">Pilih keputusan</option>
                                @foreach ($pilihanKeputusan as $pilihan)
                                    <option value="{{ $pilihan }}" @selected(old('keputusan') === $pilihan)>{{ $labelKeputusan[$pilihan] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-field form-field-full">
                            <label for="alasan_tinjauan">Alasan / hasil klarifikasi</label>
                            <textarea id="alasan_tinjauan" name="alasan_tinjauan" required>{{ old('alasan_tinjauan') }}</textarea>
                            <p class="form-hint">Catatan ini dikirim kepada Pendonor sebagai penjelasan. Tulis dengan bahasa yang mudah dipahami dan jangan mencantumkan informasi pihak lain.</p>
                        </div>
                    </div>
                    <div class="form-actions"><button class="button button-primary" type="submit">Simpan Keputusan</button></div>
                </form>
            </section>
        @endif
    </div>
@endsection
