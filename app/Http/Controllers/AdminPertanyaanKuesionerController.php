<?php

namespace App\Http\Controllers;

use App\Models\PertanyaanKuesioner;
use App\Rules\MySqlTextBytes;
use App\Support\KuesionerPemicu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminPertanyaanKuesionerController extends Controller
{
    public function index(): View
    {
        $pertanyaan = PertanyaanKuesioner::query()
            ->orderByDesc('status_aktif')
            ->orderBy('urutan')
            ->orderBy('id_pertanyaan')
            ->get();

        return view('admin.pertanyaan.index', [
            'pertanyaan' => $pertanyaan,
            'jumlahAktifBelumDikonfigurasi' => $pertanyaan
                ->where('status_aktif', true)
                ->where('konfigurasi_pemicu', KuesionerPemicu::BELUM_DIKONFIGURASI)
                ->count(),
        ]);
    }

    public function create(): View
    {
        return view('admin.pertanyaan.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatedQuestion($request);

        PertanyaanKuesioner::create([
            'teks_pertanyaan' => $validated['teks_pertanyaan'],
            'kategori' => $validated['kategori'] ?? null,
            'jenis_jawaban' => $validated['jenis_jawaban'],
            'urutan' => $validated['urutan'],
            'status_aktif' => (bool) $validated['status_aktif'],
            'konfigurasi_pemicu' => $validated['konfigurasi_pemicu'],
        ]);

        return redirect()
            ->route('admin.pertanyaan.index')
            ->with('success', 'Pertanyaan kuesioner berhasil ditambahkan.');
    }

    public function edit(PertanyaanKuesioner $pertanyaan): View
    {
        return view('admin.pertanyaan.edit', ['pertanyaan' => $pertanyaan]);
    }

    public function update(Request $request, PertanyaanKuesioner $pertanyaan): RedirectResponse
    {
        $validated = $this->validatedQuestion($request);

        $atributBaru = [
            'teks_pertanyaan' => $validated['teks_pertanyaan'],
            'kategori' => $validated['kategori'] ?? null,
            'jenis_jawaban' => $validated['jenis_jawaban'],
            'konfigurasi_pemicu' => $validated['konfigurasi_pemicu'],
        ];

        // Baris pertanyaan dikunci eksklusif sebelum memeriksa jawaban; pengiriman kuesioner memegang
        // shared lock pada baris yang sama, sehingga pemeriksaan dan perubahan tidak dapat diselip.
        $terkunci = DB::transaction(function () use ($pertanyaan, $atributBaru, $validated): bool {
            $pertanyaanTerkunci = PertanyaanKuesioner::query()
                ->whereKey($pertanyaan->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (KuesionerPemicu::perubahanTerkunci($pertanyaanTerkunci, $atributBaru)) {
                return true;
            }

            $pertanyaanTerkunci->update($atributBaru + [
                'urutan' => $validated['urutan'],
                'status_aktif' => (bool) $validated['status_aktif'],
            ]);

            return false;
        });

        if ($terkunci) {
            return redirect()
                ->route('admin.pertanyaan.edit', $pertanyaan)
                ->withInput()
                ->withErrors(['pertanyaan' => KuesionerPemicu::ATRIBUT_TERKUNCI]);
        }

        return redirect()
            ->route('admin.pertanyaan.index')
            ->with('success', 'Pertanyaan kuesioner berhasil diperbarui.');
    }

    public function destroy(PertanyaanKuesioner $pertanyaan): RedirectResponse
    {
        if ($pertanyaan->jawabanKuesioner()->exists()) {
            return redirect()
                ->route('admin.pertanyaan.index')
                ->withErrors([
                    'pertanyaan' => 'Pertanyaan yang sudah memiliki jawaban tidak dapat dihapus. Nonaktifkan pertanyaan untuk menjaga riwayat jawaban.',
                ]);
        }

        $pertanyaan->delete();

        return redirect()
            ->route('admin.pertanyaan.index')
            ->with('success', 'Pertanyaan kuesioner berhasil dihapus.');
    }

    private function validatedQuestion(Request $request): array
    {
        $validated = $request->validate([
            'teks_pertanyaan' => ['required', 'string', new MySqlTextBytes],
            'kategori' => ['nullable', 'string', 'max:100'],
            'jenis_jawaban' => [
                'required',
                Rule::in(['YA_TIDAK', 'TEKS']),
            ],
            'urutan' => ['required', 'integer', 'between:-2147483648,2147483647'],
            'status_aktif' => ['required', 'boolean'],
            'konfigurasi_pemicu' => ['required', Rule::in(array_keys(KuesionerPemicu::KONFIGURASI))],
        ]);

        if (! KuesionerPemicu::sesuaiJenis($validated['jenis_jawaban'], $validated['konfigurasi_pemicu'])) {
            throw ValidationException::withMessages([
                'konfigurasi_pemicu' => 'Konfigurasi pemicu tidak sesuai dengan jenis jawaban.',
            ]);
        }

        if ((bool) $validated['status_aktif']
            && $validated['konfigurasi_pemicu'] === KuesionerPemicu::BELUM_DIKONFIGURASI) {
            throw ValidationException::withMessages([
                'status_aktif' => 'Pertanyaan aktif harus memiliki konfigurasi pemicu yang sudah ditetapkan.',
            ]);
        }

        return $validated;
    }
}
