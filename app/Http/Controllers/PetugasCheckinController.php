<?php

namespace App\Http\Controllers;

use App\Models\JadwalPelayanan;
use App\Models\PemesananDonor;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PetugasCheckinController extends Controller
{
    private const CODE_PATTERN = '/\AUDD-[0-9A-F]{12}\z/';

    public function index(Request $request): View
    {
        $petugas = $this->authenticatedPetugas($request);
        $submittedCode = $request->query('kode_checkin');
        $normalizedCode = null;
        $pemesanan = null;
        $lookupError = null;
        $eligibilityMessage = null;
        $canCheckIn = false;
        $pemesananTidakHadir = collect();
        $agendaHariIni = collect();
        $cari = trim((string) $request->query('cari', ''));

        if ($submittedCode === null) {
            $sekarangWib = CarbonImmutable::now('Asia/Jakarta');
            // Daftar hari ini: petugas tetap bisa menemukan pendonor yang lupa kode check-in.
            $agendaHariIni = PemesananDonor::query()
                ->whereIn('status_pemesanan', ['TERJADWAL', 'CHECK_IN'])
                ->whereHas('jadwalPelayanan', fn ($query) => $query->whereDate('tanggal', $sekarangWib->toDateString()))
                ->when($cari !== '', fn ($query) => $query->whereHas('pendonor', function ($query) use ($cari): void {
                    $query->where('nomor_donor', $cari)
                        ->orWhere('nik', $cari)
                        ->orWhere('nama_lengkap', 'like', '%'.addcslashes($cari, '%_\\').'%');
                }))
                ->with(['pendonor', 'jadwalPelayanan', 'kuesionerPradonasi'])
                ->get()
                ->sortBy(fn (PemesananDonor $item) => [$item->jadwalPelayanan->jam_mulai, $item->pendonor->nama_lengkap])
                ->values();

            $pemesananTidakHadir = PemesananDonor::query()
                ->where('status_pemesanan', 'TERJADWAL')
                ->whereNull('waktu_checkin')
                ->whereHas('jadwalPelayanan', function ($query) use ($sekarangWib): void {
                    $query->whereDate('tanggal', '<=', $sekarangWib->toDateString());
                })
                ->whereDoesntHave('kuesionerPradonasi', fn ($query) => $query->where('status_tinjauan', 'MENUNGGU_TINJAUAN'))
                ->with(['pendonor', 'jadwalPelayanan'])
                ->orderBy('id_pemesanan')
                ->get()
                ->filter(fn (PemesananDonor $item): bool => $this->jadwalSudahSelesai($item->jadwalPelayanan, $sekarangWib));
        }

        if ($submittedCode !== null) {
            $normalizedCode = $this->normalizeCode($submittedCode);

            if (! preg_match(self::CODE_PATTERN, $normalizedCode)) {
                $lookupError = 'Format kode check-in tidak valid. Gunakan UDD- diikuti 12 karakter heksadesimal.';
            } else {
                $pemesanan = PemesananDonor::query()
                    ->where('kode_checkin', $normalizedCode)
                    ->with(['pendonor', 'jadwalPelayanan', 'kuesionerPradonasi'])
                    ->first();

                if ($pemesanan === null) {
                    $lookupError = 'Kode check-in tidak ditemukan.';
                } else {
                    $eligibilityMessage = $this->newCheckinUnavailableReason(
                        $pemesanan,
                        $normalizedCode
                    );
                    $canCheckIn = $eligibilityMessage === null;
                }
            }
        }

        return view('petugas.check-in', [
            'petugas' => $petugas,
            'normalizedCode' => $normalizedCode,
            'pemesanan' => $pemesanan,
            'lookupError' => $lookupError,
            'eligibilityMessage' => $eligibilityMessage,
            'canCheckIn' => $canCheckIn,
            'pemesananTidakHadir' => $pemesananTidakHadir,
            'agendaHariIni' => $agendaHariIni,
            'cari' => $cari,
        ]);
    }

    public function markNoShow(Request $request, string $pemesanan): RedirectResponse
    {
        $this->authenticatedPetugas($request);

        DB::transaction(function () use ($pemesanan): void {
            $pemesananTerkunci = PemesananDonor::query()
                ->whereKey($pemesanan)
                ->lockForUpdate()
                ->firstOrFail();

            $pemesananTerkunci->load(['jadwalPelayanan', 'kuesionerPradonasi']);

            // Penahanan yang belum ditinjau bukan ketidakhadiran; ditutup lewat antrean tinjauan (KEDALUWARSA).
            if ($pemesananTerkunci->kuesionerPradonasi?->status_tinjauan === 'MENUNGGU_TINJAUAN') {
                throw ValidationException::withMessages([
                    'pemesanan' => 'Pemesanan ini masih menunggu tinjauan kuesioner sehingga tidak dapat ditandai Tidak Hadir.',
                ]);
            }

            if ($pemesananTerkunci->status_pemesanan !== 'TERJADWAL'
                || $pemesananTerkunci->waktu_checkin !== null
                || ! $this->jadwalSudahSelesai($pemesananTerkunci->jadwalPelayanan, CarbonImmutable::now('Asia/Jakarta'))) {
                throw ValidationException::withMessages([
                    'pemesanan' => 'Pendaftaran donor ini belum memenuhi syarat untuk ditandai tidak hadir.',
                ]);
            }

            $pemesananTerkunci->update(['status_pemesanan' => 'TIDAK_HADIR']);
        });

        return redirect()
            ->route('petugas.check-in.index')
            ->with('success', 'Pendaftaran donor berhasil ditandai Tidak Hadir.');
    }

    // Aturan sama dengan markNoShow, untuk semua pendaftaran satu jadwal sekaligus.
    public function markNoShowJadwal(Request $request, JadwalPelayanan $jadwal): RedirectResponse
    {
        $this->authenticatedPetugas($request);

        if (! $this->jadwalSudahSelesai($jadwal, CarbonImmutable::now('Asia/Jakarta'))) {
            throw ValidationException::withMessages([
                'jadwal' => 'Jadwal ini belum selesai, sehingga pendaftarannya belum dapat ditandai Tidak Hadir.',
            ]);
        }

        $jumlah = DB::transaction(fn (): int => PemesananDonor::query()
            ->where('id_jadwal', $jadwal->id_jadwal)
            ->where('status_pemesanan', 'TERJADWAL')
            ->whereNull('waktu_checkin')
            ->whereDoesntHave('kuesionerPradonasi', fn ($query) => $query->where('status_tinjauan', 'MENUNGGU_TINJAUAN'))
            ->lockForUpdate()
            ->get()
            ->each(fn (PemesananDonor $item) => $item->update(['status_pemesanan' => 'TIDAK_HADIR']))
            ->count());

        return redirect()
            ->route('petugas.check-in.index')
            ->with('success', $jumlah.' pendaftaran ditandai Tidak Hadir.');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authenticatedPetugas($request);

        $normalizedCode = $this->normalizeCode($request->input('kode_checkin'));
        $request->merge(['kode_checkin' => $normalizedCode]);
        $request->validate([
            'kode_checkin' => ['required', 'regex:'.self::CODE_PATTERN],
        ], [
            'kode_checkin.required' => 'Kode check-in wajib diisi.',
            'kode_checkin.regex' => 'Format kode check-in tidak valid. Gunakan UDD- diikuti 12 karakter heksadesimal.',
        ]);

        $idempotent = DB::transaction(function () use ($normalizedCode): bool {
            $pemesanan = PemesananDonor::query()
                ->where('kode_checkin', $normalizedCode)
                ->lockForUpdate()
                ->first();

            if ($pemesanan === null) {
                $this->reject('Kode check-in tidak ditemukan.');
            }

            $pemesanan->load(['jadwalPelayanan', 'kuesionerPradonasi']);

            if (
                $pemesanan->status_pemesanan === 'CHECK_IN'
                && $pemesanan->waktu_checkin !== null
            ) {
                return true;
            }

            $unavailableReason = $this->newCheckinUnavailableReason(
                $pemesanan,
                $normalizedCode
            );

            if ($unavailableReason !== null) {
                $this->reject($unavailableReason);
            }

            $pemesanan->update([
                'status_pemesanan' => 'CHECK_IN',
                'waktu_checkin' => now(),
            ]);

            return false;
        });

        return redirect()
            ->route('petugas.check-in.index', ['kode_checkin' => $normalizedCode])
            ->with(
                'success',
                $idempotent
                    ? 'Pendonor ini sudah berhasil check-in.'
                    : 'Check-in Pendonor berhasil.'
            );
    }

    private function authenticatedPetugas(Request $request): object
    {
        $petugas = $request->user()->petugas()->first();

        abort_if(
            $petugas === null,
            409,
            'Relasi akun PETUGAS dengan profil Petugas tidak konsisten.'
        );

        return $petugas;
    }

    private function normalizeCode(mixed $code): string
    {
        return strtoupper(trim(is_string($code) ? $code : ''));
    }

    private function newCheckinUnavailableReason(
        PemesananDonor $pemesanan,
        string $normalizedCode
    ): ?string {
        if (
            $pemesanan->status_pemesanan === 'CHECK_IN'
            && $pemesanan->waktu_checkin !== null
        ) {
            return 'Pendonor ini sudah berhasil check-in.';
        }

        if (
            $pemesanan->status_pemesanan === 'CHECK_IN'
            && $pemesanan->waktu_checkin === null
        ) {
            return 'Data check-in tidak konsisten: status CHECK_IN belum memiliki waktu check-in.';
        }

        if (
            $pemesanan->status_pemesanan === 'TERJADWAL'
            && $pemesanan->waktu_checkin !== null
        ) {
            return 'Data check-in tidak konsisten: pendaftaran berstatus Terjadwal sudah memiliki waktu check-in.';
        }

        if ($pemesanan->status_pemesanan !== 'TERJADWAL') {
            $statusLabel = ['DIBATALKAN' => 'Dibatalkan', 'TIDAK_HADIR' => 'Tidak Hadir', 'SELESAI' => 'Selesai'][$pemesanan->status_pemesanan] ?? $pemesanan->status_pemesanan;

            return 'Pendaftaran donor berstatus '.$statusLabel.' tidak dapat menjalani check-in baru.';
        }

        if ($pemesanan->kode_checkin !== $normalizedCode) {
            return 'Kode Check-in tidak sesuai dengan pendaftaran donor ini.';
        }

        if ($pemesanan->kuesionerPradonasi === null) {
            return 'Check-in belum dapat dilakukan karena Kuesioner Donor belum tersedia.';
        }

        $todayWib = CarbonImmutable::now('Asia/Jakarta')->toDateString();

        if ($pemesanan->jadwalPelayanan->tanggal->toDateString() !== $todayWib) {
            return 'Check-in baru hanya dapat dilakukan pada tanggal jadwal menurut WIB.';
        }

        if ($pemesanan->jadwalPelayanan->status_jadwal === 'DIBATALKAN') {
            return 'Check-in tidak dapat dilakukan karena jadwal dibatalkan.';
        }

        if ($this->pelayananBelumDimulai($pemesanan)) {
            return 'Waktu pelayanan untuk jadwal ini belum dimulai.';
        }

        if ($this->pelayananSudahBerakhir($pemesanan)) {
            return 'Waktu pelayanan untuk jadwal ini sudah berakhir.';
        }

        if ($pemesanan->waktu_checkin !== null) {
            return 'Check-in tidak dapat dilakukan karena waktu check-in sudah terisi.';
        }

        return null;
    }

    private function pelayananBelumDimulai(PemesananDonor $pemesanan): bool
    {
        $sekarangWib = CarbonImmutable::now('Asia/Jakarta');
        $tanggalJadwal = $pemesanan->jadwalPelayanan->tanggal->toDateString();
        $waktuMulai = CarbonImmutable::parse(
            $tanggalJadwal.' '.$pemesanan->jadwalPelayanan->jam_mulai,
            'Asia/Jakarta'
        );

        return $sekarangWib->lt($waktuMulai);
    }

    private function pelayananSudahBerakhir(PemesananDonor $pemesanan): bool
    {
        $sekarangWib = CarbonImmutable::now('Asia/Jakarta');
        $tanggalJadwal = $pemesanan->jadwalPelayanan->tanggal->toDateString();
        $waktuSelesai = CarbonImmutable::parse(
            $tanggalJadwal.' '.$pemesanan->jadwalPelayanan->jam_selesai,
            'Asia/Jakarta'
        );

        return $sekarangWib->gt($waktuSelesai);
    }

    private function jadwalSudahSelesai(JadwalPelayanan $jadwal, CarbonImmutable $sekarangWib): bool
    {
        $tanggalJadwal = $jadwal->tanggal->toDateString();

        if ($tanggalJadwal < $sekarangWib->toDateString()) {
            return true;
        }

        if ($tanggalJadwal > $sekarangWib->toDateString()) {
            return false;
        }

        $waktuSelesai = CarbonImmutable::parse(
            $tanggalJadwal.' '.$jadwal->jam_selesai,
            'Asia/Jakarta'
        );

        return $sekarangWib->gt($waktuSelesai);
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages([
            'kode_checkin' => $message,
        ]);
    }
}
