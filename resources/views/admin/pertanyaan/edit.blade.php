@extends('layouts.app')

@section('title', 'Edit Pertanyaan Kuesioner | Donor Darah UDD')

@section('content')
    <div class="container page-shell page-shell-narrow">
        <header class="page-header">
            <div class="page-header-main">
                <h1 class="page-title">Edit Pertanyaan Kuesioner</h1>
            </div>
            <a class="button button-secondary" href="{{ route('admin.pertanyaan.index') }}">Batal</a>
        </header>

        @include('partials.alerts')

        <form class="form-panel page-section" method="POST" action="{{ route('admin.pertanyaan.update', $pertanyaan) }}">
                @csrf
                @method('PUT')

                <div class="form-grid">
                    <div class="form-field form-field-full">
                        <label for="teks_pertanyaan">Pertanyaan</label>
                        <textarea id="teks_pertanyaan" name="teks_pertanyaan" required>{{ old('teks_pertanyaan', $pertanyaan->teks_pertanyaan) }}</textarea>
                    </div>
                    <div class="form-field">
                        <label for="kategori">Kategori <span class="form-hint">(opsional)</span></label>
                        <input id="kategori" type="text" name="kategori" value="{{ old('kategori', $pertanyaan->kategori) }}" maxlength="100">
                    </div>
                    <div class="form-field">
                        <label for="jenis_jawaban">Jenis Jawaban</label>
                        <select id="jenis_jawaban" name="jenis_jawaban" required>
                            @foreach (['YA_TIDAK', 'TEKS'] as $jenis)
                                <option value="{{ $jenis }}" @selected(old('jenis_jawaban', $pertanyaan->jenis_jawaban) === $jenis)>{{ ['YA_TIDAK' => 'Ya/Tidak', 'TEKS' => 'Teks'][$jenis] ?? $jenis }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="urutan">Urutan</label>
                        <input id="urutan" type="number" name="urutan" value="{{ old('urutan', $pertanyaan->urutan) }}" required>
                    </div>
                    <div class="form-field form-field-full">
                        <label for="konfigurasi_pemicu">Konfigurasi Pemicu Tinjauan</label>
                        <select id="konfigurasi_pemicu" name="konfigurasi_pemicu" required>
                            @foreach (\App\Support\KuesionerPemicu::KONFIGURASI as $nilai => $label)
                                <option value="{{ $nilai }}" @selected(old('konfigurasi_pemicu', $pertanyaan->konfigurasi_pemicu) === $nilai)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="form-hint">Hanya menahan penerbitan kode check-in untuk ditinjau Petugas, bukan keputusan medis. Pertanyaan aktif wajib dikonfigurasi. Setelah pertanyaan memiliki jawaban, teks, kategori, jenis jawaban, dan konfigurasi tidak dapat diubah (konfigurasi hanya dapat ditetapkan sekali dari "Belum dikonfigurasi").</p>
                    </div>
                    <div class="form-field">
                        <label for="status_aktif">Status</label>
                        <select id="status_aktif" name="status_aktif" required>
                            <option value="1" @selected((string) old('status_aktif', $pertanyaan->status_aktif ? '1' : '0') === '1')>Aktif</option>
                            <option value="0" @selected((string) old('status_aktif', $pertanyaan->status_aktif ? '1' : '0') === '0')>Nonaktif</option>
                        </select>
                    </div>
                </div>

                <div class="form-actions">
                    <button class="button button-primary" type="submit">Perbarui Pertanyaan</button>
                </div>
        </form>
    </div>
@endsection
