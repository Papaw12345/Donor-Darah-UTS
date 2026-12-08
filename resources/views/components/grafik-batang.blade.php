{{-- Grafik batang horizontal HTML: teks tetap berukuran asli di layar sempit (SVG mengecilkan teks ikut lebar).
     baris: [label, nilai, teks, tambahan?, warna?, kecil?, judul?]; lebar batang = nilai / maks. --}}
@props(['label', 'baris', 'maks' => null])
@php $maks = max(1, $maks ?? collect($baris)->max('nilai')); @endphp
<div {{ $attributes->class('grafik-batang') }} role="group" aria-label="{{ $label }}">
    @foreach ($baris as $b)
        <div @class(['batang-baris', 'batang-kecil' => $b['kecil'] ?? false]) @if (! empty($b['judul'])) title="{{ $b['judul'] }}" @endif>
            <span class="batang-label">{{ $b['label'] }}</span>
            <span class="batang-trek">
                <span class="batang" style="--w: {{ round($b['nilai'] / $maks, 4) }}; --c: var(--{{ $b['warna'] ?? 'series-1' }})"></span>
                <span class="batang-nilai">{{ $b['teks'] }}@if (! empty($b['tambahan'])) <span class="batang-tambahan">{{ $b['tambahan'] }}</span>@endif</span>
            </span>
        </div>
    @endforeach
</div>
