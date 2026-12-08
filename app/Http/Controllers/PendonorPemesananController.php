<?php

namespace App\Http\Controllers;

use App\Models\JadwalPelayanan;
use App\Models\KuesionerPradonasi;
use App\Models\PemesananDonor;
use App\Models\Pendonor;
use App\Support\PendonorDonorBerikutnyaCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PendonorPemesananController extends Controller
{
    private const SAME_SCHEDULE_BLOCKING_STATUSES = [
        'TERJADWAL',
        'CHECK_IN',
        'SELESAI',
        'TIDAK_HADIR',
        'DIHENTIKAN_PRASELEKSI',
    ];

    public function index(Request $request): View
    {
        $pendonor = $request->user()
            ->pendonor()
            ->firstOrFail();

        $pemesanan = PemesananDonor::query()
            ->where('pemesanan_donor.id_pendonor', $pendonor->id_pendonor)
            ->whereIn('pemesanan_donor.status_pemesanan', ['TERJADWAL', 'CHECK_IN'])
            ->join(
                'jadwal_pelayanan',
                'jadwal_pelayanan.id_jadwal',
                '=',
                'pemesanan_donor.id_jadwal'
            )
            ->select('pemesanan_donor.*')
            ->with('jadwalPelayanan')
            ->orderBy('jadwal_pelayanan.tanggal')
            ->orderBy('jadwal_pelayanan.jam_mulai')
            ->orderBy('pemesanan_donor.waktu_pemesanan')
            ->get();

        $bolehDibatalkan = $pemesanan
            ->filter(fn (PemesananDonor $item): bool => $item->status_pemesanan === 'TERJADWAL'
                && $item->jadwalPelayanan->tanggal->gte(today('Asia/Jakarta'))
                && ! $this->pelayananSudahBerakhir($item->jadwalPelayanan))
            ->pluck('id_pemesanan')
            ->all();

        return view('pendonor.pemesanan', [
            'pemesanan' => $pemesanan,
            'bolehDibatalkan' => $bolehDibatalkan,
        ]);
    }

    public function store(
        Request $request,
        JadwalPelayanan $jadwal,
        PendonorDonorBerikutnyaCalculator $calculator
    ): RedirectResponse
    {
        $akun = $request->user();
        $pendonorTerautentikasi = $akun->pendonor()->firstOrFail();

        DB::transaction(function () use (
            $akun,
            $jadwal,
            $pendonorTerautentikasi,
            $calculator
        ): void {
            $pendonor = Pendonor::query()
                ->whereKey($pendonorTerautentikasi->id_pendonor)
                ->where('id_akun', $akun->id_akun)
                ->lockForUpdate()
                ->firstOrFail();

            $jadwalTerkunci = JadwalPelayanan::query()
                ->whereKey($jadwal->id_jadwal)
                ->lockForUpdate()
                ->firstOrFail();

            $tanggalJadwal = CarbonImmutable::parse(
                $jadwalTerkunci->tanggal->format('Y-m-d'),
                'Asia/Jakarta'
            )->startOfDay();

            if ($jadwalTerkunci->status_jadwal !== 'DIBUKA') {
                $this->reject('Jadwal donor tidak dibuka untuk pendaftaran.');
            }

            if ($tanggalJadwal->lt(today('Asia/Jakarta'))) {
                $this->reject('Jadwal donor yang sudah lewat tidak dapat dipilih.');
            }

            if ($this->pelayananSudahBerakhir($jadwalTerkunci)) {
                $this->reject('Waktu pelayanan untuk jadwal ini sudah berakhir.');
            }

            if (CarbonImmutable::parse($pendonor->tanggal_lahir->toDateString(), 'Asia/Jakarta')
                ->addYearsNoOverflow(17)->gt($tanggalJadwal)) {
                $this->reject('Usia Pendonor pada tanggal jadwal harus minimal 17 tahun.');
            }

            $jumlahPemesanan = PemesananDonor::query()
                ->where('id_jadwal', $jadwalTerkunci->id_jadwal)
                ->whereIn(
                    'status_pemesanan',
                    PemesananDonor::CAPACITY_CONSUMING_STATUSES
                )
                ->count();

            if ($jumlahPemesanan >= $jadwalTerkunci->kapasitas) {
                $this->reject('Kapasitas jadwal sudah penuh.');
            }

            $pemesananPenghalangAda = PemesananDonor::query()
                ->where('id_pendonor', $pendonor->id_pendonor)
                ->where('id_jadwal', $jadwalTerkunci->id_jadwal)
                ->whereIn('status_pemesanan', self::SAME_SCHEDULE_BLOCKING_STATUSES)
                ->exists();

            if ($pemesananPenghalangAda) {
                $this->reject('Pendaftaran donor untuk jadwal ini sudah pernah dibuat.');
            }

            $informasiDonorBerikutnya = $calculator->calculate(
                $pendonor,
                $tanggalJadwal
            );

            if ($informasiDonorBerikutnya['ditolak_permanen']) {
                $this->reject('Pendonor dengan penolakan permanen tidak dapat mendaftar jadwal donor.');
            }

            if (! $informasiDonorBerikutnya['interval_terpenuhi']) {
                $this->reject('Jadwal belum memenuhi interval donor minimal dua bulan.');
            }

            if (! $informasiDonorBerikutnya['frekuensi_terpenuhi']) {
                $this->reject('Batas frekuensi donor tahun kalender tersebut sudah tercapai.');
            }

            PemesananDonor::create([
                'id_pendonor' => $pendonor->id_pendonor,
                'id_jadwal' => $jadwalTerkunci->id_jadwal,
                'waktu_pemesanan' => now(),
                'kode_checkin' => null,
                'waktu_checkin' => null,
                'status_pemesanan' => 'TERJADWAL',
                // Snapshot domisili saat pesan: histori wilayah tidak berubah saat profil diperbarui.
                'kode_kelurahan_saat_pesan' => $pendonor->kode_kelurahan,
            ]);
        });

        return redirect()
            ->route('pendonor.pemesanan.index')
            ->with('success', 'Pendaftaran donor berhasil.');
    }

    public function cancel(Request $request, string $pemesanan): RedirectResponse
    {
        $pendonor = $request->user()
            ->pendonor()
            ->firstOrFail();

        DB::transaction(function () use ($pemesanan, $pendonor): void {
            $pemesananTerkunci = PemesananDonor::query()
                ->whereKey($pemesanan)
                ->where('id_pendonor', $pendonor->id_pendonor)
                ->lockForUpdate()
                ->firstOrFail();

            if ($pemesananTerkunci->status_pemesanan !== 'TERJADWAL') {
                $this->reject('Pendaftaran donor ini tidak dapat dibatalkan.');
            }

            $jadwal = JadwalPelayanan::query()
                ->whereKey($pemesananTerkunci->id_jadwal)
                ->firstOrFail();

            if ($jadwal->tanggal->lt(today('Asia/Jakarta'))) {
                $this->reject('Pendaftaran donor dengan jadwal yang sudah lewat tidak dapat dibatalkan.');
            }

            if ($this->pelayananSudahBerakhir($jadwal)) {
                $this->reject('Waktu pelayanan untuk jadwal ini sudah berakhir.');
            }

            $pemesananTerkunci->update([
                'status_pemesanan' => 'DIBATALKAN',
            ]);

            KuesionerPradonasi::query()
                ->where('id_pemesanan', $pemesananTerkunci->id_pemesanan)
                ->where('status_tinjauan', 'MENUNGGU_TINJAUAN')
                ->update([
                    'status_tinjauan' => 'DIBATALKAN',
                    'waktu_tinjauan' => now(),
                    'alasan_tinjauan' => 'Pemesanan dibatalkan oleh Pendonor.',
                ]);
        });

        return redirect()
            ->route('pendonor.pemesanan.index')
            ->with('success', 'Pendaftaran Donor berhasil dibatalkan.');
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages([
            'pemesanan' => $message,
        ]);
    }

    private function pelayananSudahBerakhir(JadwalPelayanan $jadwal): bool
    {
        $sekarangWib = CarbonImmutable::now('Asia/Jakarta');
        $tanggalJadwal = $jadwal->tanggal->toDateString();

        if ($tanggalJadwal !== $sekarangWib->toDateString()) {
            return false;
        }

        $waktuSelesai = CarbonImmutable::parse(
            $tanggalJadwal.' '.$jadwal->jam_selesai,
            'Asia/Jakarta'
        );

        return $sekarangWib->gt($waktuSelesai);
    }
}
