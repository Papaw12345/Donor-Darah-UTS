{{-- Identitas untuk dicocokkan dengan KTP dan riwayat donor (formulir PMI: "Sekarang donor yang ke ... kali", "donor terakhir"). --}}
@php($riwayat = $pendonor->ringkasanRiwayatDonor())
<div class="identity-item"><dt>NIK</dt><dd>{{ $pendonor->nikTersamar() }}</dd></div>
<div class="identity-item"><dt>Tanggal Lahir</dt><dd>{{ $pendonor->tanggal_lahir->format('d-m-Y') }} ({{ $pendonor->tanggal_lahir->age }} tahun)</dd></div>
<div class="identity-item"><dt>Donor berhasil sebelumnya</dt><dd>{{ $riwayat['donor_berhasil'] }} kali</dd></div>
<div class="identity-item"><dt>Donor terakhir</dt><dd>{{ $riwayat['donor_terakhir']?->format('d-m-Y') ?? 'Belum pernah' }}</dd></div>
<div class="identity-item"><dt>Riwayat penolakan</dt><dd>{{ $riwayat['ditunda'] }} kali ditunda, {{ $riwayat['ditolak'] }} kali ditolak</dd></div>
