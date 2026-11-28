@extends('layouts.app')

@section('title', 'Edit Petugas | Donor Darah UDD')

@section('content')
    <div class="container page-shell page-shell-narrow">
        <header class="page-header">
            <div class="page-header-main">
                <h1 class="page-title">Edit Petugas</h1>
            </div>
            <a class="button button-secondary" href="{{ route('admin.petugas.index') }}">Batal</a>
        </header>

        @include('partials.alerts')

        <dl class="context-strip">
            <div>
                <dt>Nomor Petugas</dt>
                <dd>{{ $petugas->nomor_petugas }}</dd>
            </div>
            <div>
                <dt>Nama Petugas</dt>
                <dd>{{ $petugas->nama_petugas }}</dd>
            </div>
            <div>
                <dt>Status akun</dt>
                <dd>
                    <span class="status-badge {{ $akun->status_akun === 'AKTIF' ? 'status-success' : 'status-neutral' }}">
                        {{ $akun->status_akun === 'AKTIF' ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </dd>
            </div>
        </dl>

        <form class="form-panel page-section" method="POST" action="{{ route('admin.petugas.update', $petugas) }}">
                @csrf
                @method('PUT')

                <div class="form-grid">
                    <div class="form-field form-field-full">
                        <label for="email">Email</label>
                        <input id="email" type="email" name="email" value="{{ old('email', $akun->email) }}" required>
                    </div>
                    <div class="form-field">
                        <label for="nama_petugas">Nama Petugas</label>
                        <input id="nama_petugas" type="text" name="nama_petugas" value="{{ old('nama_petugas', $petugas->nama_petugas) }}" maxlength="150" required>
                    </div>
                    <div class="form-field form-field-full">
                        <input type="hidden" name="boleh_meninjau_kuesioner" value="0">
                        <label for="boleh_meninjau_kuesioner">
                            <input id="boleh_meninjau_kuesioner" type="checkbox" name="boleh_meninjau_kuesioner" value="1" @checked((string) old('boleh_meninjau_kuesioner', $petugas->boleh_meninjau_kuesioner ? '1' : '0') === '1')>
                            Berwenang meninjau kuesioner pradonasi
                        </label>
                        <p class="form-hint">Berikan hanya kepada petugas terlatih yang ditetapkan UDD untuk mengkaji jawaban kesehatan (Permenkes 91/2015 Lampiran hlm. 53).</p>
                    </div>
                </div>

                <div class="form-actions">
                    <button class="button button-primary" type="submit">Perbarui Petugas</button>
                </div>
        </form>
    </div>
@endsection
