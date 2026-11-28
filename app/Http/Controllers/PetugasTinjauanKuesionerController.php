<?php

namespace App\Http\Controllers;

use App\Models\KuesionerPradonasi;
use App\Models\Pemberitahuan;
use App\Models\PemesananDonor;
use App\Models\Petugas;
use App\Rules\MySqlTextBytes;
use App\Support\KodeCheckinGenerator;
use App\Support\KuesionerPemicu;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PetugasTinjauanKuesionerController extends Controller
{
    public function index(Request $request): View
    {
        $petugas = $this->authorizedReviewer($request);
        $sekarangWib = CarbonImmutable::now('Asia/Jakarta');

        $menunggu = PemesananDonor::query()
            ->where('status_pemesanan', 'TERJADWAL')
            ->whereNull('kode_checkin')
            ->whereHas('kuesionerPradonasi', fn ($query) => $query->where('status_tinjauan', 'MENUNGGU_TINJAUAN'))
            ->with(['pendonor', 'jadwalPelayanan', 'kuesionerPradonasi'])
            ->withCount(['kuesionerPradonasi as jumlah_butir_ditahan' => function ($query): void {
                $query->join('jawaban_kuesioner', 'jawaban_kuesioner.id_kuesioner', '=', 'kuesioner_pradonasi.id_kuesioner')
                    ->whereIn('jawaban_kuesioner.hasil_evaluasi_pemicu', [
                        KuesionerPemicu::MEMICU,
                        KuesionerPemicu::TIDAK_DAPAT_DIEVALUASI,
                    ]);
            }])
            ->orderBy('id_pemesanan')
            ->get();

        [$antreanLewatWaktu, $antreanAktif] = $menunggu->partition(
            fn (PemesananDonor $item): bool => $this->pelayananSudahBerakhir($item, $sekarangWib)
        );

        return view('petugas.tinjauan-kuesioner-index', [
            'petugas' => $petugas,
            'antreanAktif' => $antreanAktif->values(),
            'antreanLewatWaktu' => $antreanLewatWaktu->values(),
        ]);
    }

    public function show(Request $request, PemesananDonor $pemesanan): View
    {
        $petugas = $this->authorizedReviewer($request);

        $pemesanan->load([
            'pendonor',
            'jadwalPelayanan',
            'kuesionerPradonasi.jawabanKuesioner.pertanyaanKuesioner',
            'kuesionerPradonasi.petugasPeninjau',
        ]);

        $kuesioner = $pemesanan->kuesionerPradonasi;

        abort_if(
            $kuesioner === null || $kuesioner->status_tinjauan === null,
            404
        );

        $jawaban = $kuesioner->jawabanKuesioner
            ->sortBy(fn ($item) => [$item->pertanyaanKuesioner->urutan, $item->id_pertanyaan])
            ->values();
        $lewatWaktu = $this->pelayananSudahBerakhir($pemesanan, CarbonImmutable::now('Asia/Jakarta'));
        $dapatDiputuskan = $kuesioner->status_tinjauan === 'MENUNGGU_TINJAUAN'
            && $pemesanan->status_pemesanan === 'TERJADWAL';

        return view('petugas.tinjauan-kuesioner', [
            'petugas' => $petugas,
            'pemesanan' => $pemesanan,
            'kuesioner' => $kuesioner,
            'jawaban' => $jawaban,
            'lewatWaktu' => $lewatWaktu,
            'dapatDiputuskan' => $dapatDiputuskan,
            'pilihanKeputusan' => $lewatWaktu
                ? ['DITUNDA', 'DITOLAK', 'KEDALUWARSA']
                : ['DILANJUTKAN', 'DITUNDA', 'DITOLAK'],
        ]);
    }

    public function store(Request $request, PemesananDonor $pemesanan, KodeCheckinGenerator $generator): RedirectResponse
    {
        $petugas = $this->authorizedReviewer($request);

        if (is_string($request->input('alasan_tinjauan'))) {
            $request->merge(['alasan_tinjauan' => trim($request->input('alasan_tinjauan'))]);
        }

        $validated = $request->validate([
            'keputusan' => ['required', Rule::in(KuesionerPemicu::KEPUTUSAN_PETUGAS)],
            'alasan_tinjauan' => ['required', 'string', 'max:65535', new MySqlTextBytes],
        ], [
            'keputusan.required' => 'Keputusan tinjauan wajib dipilih.',
            'keputusan.in' => 'Keputusan tinjauan tidak dikenal.',
            'alasan_tinjauan.required' => 'Alasan atau hasil klarifikasi wajib diisi.',
        ]);

        // Alasan ikut disimpan di pemberitahuan.isi_pesan (TEXT); batas dihitung dari isi pesan final dalam byte.
        if (MySqlTextBytes::exceedsCapacity(
            KuesionerPemicu::isiPemberitahuan($validated['keputusan'], $validated['alasan_tinjauan'])
        )) {
            throw ValidationException::withMessages([
                'alasan_tinjauan' => 'Alasan terlalu panjang untuk dikirim sebagai pemberitahuan kepada Pendonor.',
            ]);
        }

        DB::transaction(function () use ($pemesanan, $petugas, $validated, $generator): void {
            $pemesananTerkunci = PemesananDonor::query()
                ->whereKey($pemesanan->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $kuesioner = KuesionerPradonasi::query()
                ->where('id_pemesanan', $pemesananTerkunci->id_pemesanan)
                ->lockForUpdate()
                ->first();

            abort_if(
                $kuesioner === null
                    || $kuesioner->status_tinjauan !== 'MENUNGGU_TINJAUAN'
                    || $pemesananTerkunci->status_pemesanan !== 'TERJADWAL'
                    || $pemesananTerkunci->kode_checkin !== null,
                409,
                'Kuesioner ini tidak lagi menunggu tinjauan.'
            );

            $pemesananTerkunci->load('jadwalPelayanan');
            $keputusan = $validated['keputusan'];
            $lewatWaktu = $this->pelayananSudahBerakhir($pemesananTerkunci, CarbonImmutable::now('Asia/Jakarta'));

            if ($keputusan === 'DILANJUTKAN' && $lewatWaktu) {
                throw ValidationException::withMessages([
                    'keputusan' => 'Kode check-in tidak dapat diterbitkan karena waktu pelayanan sudah berakhir.',
                ]);
            }

            if ($keputusan === 'KEDALUWARSA' && ! $lewatWaktu) {
                throw ValidationException::withMessages([
                    'keputusan' => 'Penutupan karena waktu pelayanan berakhir hanya dapat dilakukan setelah jam selesai.',
                ]);
            }

            abort_if(
                $keputusan === 'DILANJUTKAN' && $pemesananTerkunci->jadwalPelayanan->status_jadwal === 'DIBATALKAN',
                409,
                'Kuesioner ini tidak lagi menunggu tinjauan.'
            );

            $kuesioner->update([
                'status_tinjauan' => $keputusan,
                'id_petugas_peninjau' => $petugas->id_petugas,
                'waktu_tinjauan' => now(),
                'alasan_tinjauan' => $validated['alasan_tinjauan'],
            ]);

            if ($keputusan === 'DILANJUTKAN') {
                $generator->terbitkan($pemesananTerkunci, 'keputusan');
            } else {
                $pemesananTerkunci->update(['status_pemesanan' => 'DIHENTIKAN_PRASELEKSI']);
            }

            Pemberitahuan::create([
                'id_pendonor' => $pemesananTerkunci->id_pendonor,
                'id_petugas_pengirim' => $petugas->id_petugas,
                'isi_pesan' => KuesionerPemicu::isiPemberitahuan($keputusan, $validated['alasan_tinjauan']),
                'waktu_dibuat' => now(),
                'waktu_dibaca' => null,
            ]);
        });

        return redirect()
            ->route('petugas.tinjauan-kuesioner.show', $pemesanan)
            ->with('success', 'Keputusan tinjauan kuesioner berhasil disimpan.');
    }

    private function authorizedReviewer(Request $request): Petugas
    {
        $petugas = $request->user()->petugas()->first();

        abort_if(
            $petugas === null,
            409,
            'Relasi akun PETUGAS dengan profil Petugas tidak konsisten.'
        );

        abort_unless(
            $petugas->boleh_meninjau_kuesioner,
            403,
            'Akun Petugas ini tidak berwenang meninjau kuesioner pradonasi.'
        );

        return $petugas;
    }

    private function pelayananSudahBerakhir(PemesananDonor $pemesanan, CarbonImmutable $sekarangWib): bool
    {
        $jadwal = $pemesanan->jadwalPelayanan;

        return $sekarangWib->gt(CarbonImmutable::parse(
            $jadwal->tanggal->toDateString().' '.$jadwal->jam_selesai,
            'Asia/Jakarta'
        ));
    }
}
