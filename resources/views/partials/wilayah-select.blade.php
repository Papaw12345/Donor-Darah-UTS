{{-- Pilihan domisili administratif bertingkat. Butuh $wilayah = DomisiliWilayah::pilihan(...). Tanpa framework frontend. --}}
@if (! $wilayah['master_tersedia'])
    <p class="form-hint" role="status">Master wilayah administratif belum tersedia. Domisili administratif dapat dilengkapi kemudian melalui halaman profil.</p>
@else
@php
    $tingkat = [
        ['name' => 'kode_provinsi', 'label' => 'Provinsi', 'placeholder' => 'Pilih provinsi'],
        ['name' => 'kode_kabupaten_kota', 'label' => 'Kabupaten/Kota', 'placeholder' => 'Pilih kabupaten/kota'],
        ['name' => 'kode_kecamatan', 'label' => 'Kecamatan', 'placeholder' => 'Pilih kecamatan'],
        ['name' => 'kode_kelurahan', 'label' => 'Kelurahan/Desa', 'placeholder' => 'Pilih kelurahan/desa'],
    ];
@endphp
@unless ($wilayah['wajib'])
    <p class="form-hint">Opsional untuk sementara. Bila diisi, pilih sampai kelurahan/desa.</p>
@endunless
<div class="form-grid" data-wilayah-cascade data-url="{{ route('wilayah.anak') }}">
    @foreach ($tingkat as $i => $t)
        <div class="form-field">
            <label for="{{ $t['name'] }}">{{ $t['label'] }} @if ($wilayah['wajib'])<span class="required-mark" aria-hidden="true">*</span>@endif</label>
            <select id="{{ $t['name'] }}" name="{{ $t['name'] }}" data-level="{{ $i }}" @required($wilayah['wajib'])>
                <option value="">{{ $t['placeholder'] }}</option>
                @foreach ($wilayah['opsi'][$i] as $opsi)
                    <option value="{{ $opsi->kode }}" @selected($wilayah['terpilih'][$i] === $opsi->kode)>{{ $opsi->nama }}</option>
                @endforeach
            </select>
            @error($t['name'])<p class="form-error">{{ $message }}</p>@enderror
        </div>
    @endforeach
</div>
<script>
(function () {
    var box = document.currentScript.previousElementSibling;
    var selects = box.querySelectorAll('select[data-level]');
    var pengendali = [];   // AbortController per tingkat: respons lama tidak boleh mengisi dropdown (race pilihan cepat)
    selects.forEach(function (sel, level) {
        sel.addEventListener('change', function () {
            for (var j = level + 1; j < selects.length; j++) {
                selects[j].length = 1;
                if (pengendali[j]) { pengendali[j].abort(); pengendali[j] = null; }
            }
            if (!sel.value || level + 1 >= selects.length) { return; }
            var induk = sel.value;
            var ctrl = typeof AbortController === 'function' ? new AbortController() : null;
            pengendali[level + 1] = ctrl;
            fetch(box.dataset.url + '?induk=' + encodeURIComponent(induk), { headers: { 'Accept': 'application/json' }, signal: ctrl ? ctrl.signal : undefined })
                .then(function (r) { return r.ok ? r.json() : []; })
                .then(function (rows) {
                    if (sel.value !== induk || pengendali[level + 1] !== ctrl) { return; }   // respons usang diabaikan
                    selects[level + 1].length = 1;
                    rows.forEach(function (w) {
                        var o = document.createElement('option');
                        o.value = w.kode; o.textContent = w.nama;
                        selects[level + 1].appendChild(o);
                    });
                })
                .catch(function (e) { if (!e || e.name !== 'AbortError') { throw e; } });
        });
    });
})();
</script>
@endif
