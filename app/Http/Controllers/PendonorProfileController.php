<?php

namespace App\Http\Controllers;

use App\Rules\MySqlTextBytes;
use App\Support\DomisiliWilayah;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PendonorProfileController extends Controller
{
    public function show(Request $request): View
    {
        $akun = $request->user();

        $pendonor = $akun->pendonor()
            ->with('golonganDarah')
            ->firstOrFail();

        return view('pendonor.profile', [
            'akun' => $akun,
            'pendonor' => $pendonor,
            'wilayah' => DomisiliWilayah::pilihan(old('kode_kelurahan', $pendonor->kode_kelurahan)),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $pendonor = $request->user()
            ->pendonor()
            ->firstOrFail();

        $validated = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'tempat_lahir' => ['required', 'string', 'max:100'],
            'alamat' => ['required', 'string', new MySqlTextBytes],
            'nomor_telepon' => ['required', 'string', 'max:20'],
            'pekerjaan' => ['nullable', 'string', 'max:100'],
            'alamat_kantor' => ['nullable', 'string', new MySqlTextBytes],
        ] + DomisiliWilayah::rules(), DomisiliWilayah::messages());

        DomisiliWilayah::assertKonsisten($validated);

        // Isian domisili kosong (mode opsional) tidak menghapus kode yang sudah tersimpan.
        $pendonor->update(collect($validated)
            ->except(['kode_provinsi', 'kode_kabupaten_kota', 'kode_kecamatan'])
            ->reject(fn ($nilai, $kolom) => $kolom === 'kode_kelurahan' && $nilai === null)
            ->all());

        return redirect()
            ->route('pendonor.profil.show')
            ->with('success', 'Profil berhasil diperbarui.');
    }
}
