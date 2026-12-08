@extends('layouts.app')

@section('title', 'Edit Jadwal Pelayanan | Donor Darah UDD')

@section('content')
    <div class="container page-shell page-shell-narrow">
        <header class="page-header">
            <div class="page-header-main">
                <h1 class="page-title">Edit Jadwal Pelayanan</h1>
            </div>
            <a class="button button-secondary" href="{{ route('admin.jadwal.index') }}">Batal</a>
        </header>

        @include('partials.alerts')

        <form class="form-panel page-section" method="POST" action="{{ route('admin.jadwal.update', $jadwal) }}">
                @csrf
                @method('PUT')

                <div class="form-grid">
                    <div class="form-field">
                        <label for="tanggal">Tanggal</label>
                        <input id="tanggal" type="date" name="tanggal" value="{{ old('tanggal', $jadwal->tanggal->format('Y-m-d')) }}" required>
                    </div>
                    <div class="form-field">
                        <label for="kapasitas">Kapasitas</label>
                        <input id="kapasitas" type="number" name="kapasitas" value="{{ old('kapasitas', $jadwal->kapasitas) }}" min="1" required>
                    </div>
                    <div class="form-field">
                        <label for="jam_mulai">Jam Mulai</label>
                        <input id="jam_mulai" type="time" name="jam_mulai" value="{{ old('jam_mulai', substr($jadwal->jam_mulai, 0, 5)) }}" required>
                    </div>
                    <div class="form-field">
                        <label for="jam_selesai">Jam Selesai</label>
                        <input id="jam_selesai" type="time" name="jam_selesai" value="{{ old('jam_selesai', substr($jadwal->jam_selesai, 0, 5)) }}" required>
                    </div>
                    <div class="form-field">
                        <label for="status_jadwal">Status</label>
                        <select id="status_jadwal" name="status_jadwal" aria-describedby="status-jadwal-help" required>
                            @foreach (['DIBUKA', 'DITUTUP', 'DIBATALKAN'] as $status)
                                <option value="{{ $status }}" @selected(old('status_jadwal', $jadwal->status_jadwal) === $status)>{{ ['DIBUKA' => 'Dibuka', 'DITUTUP' => 'Ditutup', 'DIBATALKAN' => 'Dibatalkan'][$status] }}</option>
                            @endforeach
                        </select>
                        <p class="form-hint" id="status-jadwal-help">Mengubah status menjadi Dibatalkan akan membatalkan pendaftaran terkait yang masih Terjadwal. Pendaftaran berstatus Check-in, Selesai, Dibatalkan, atau Tidak Hadir tidak berubah. Membuka kembali jadwal tidak memulihkan pendaftaran yang sudah dibatalkan.</p>
                    </div>
                </div>

                <div class="form-actions">
                    <button class="button button-primary" type="submit">Perbarui Jadwal</button>
                </div>
        </form>
    </div>
@endsection
