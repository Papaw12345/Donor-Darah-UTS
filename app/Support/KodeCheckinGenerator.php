<?php

namespace App\Support;

use App\Models\PemesananDonor;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * Penerbitan kode check-in bersama untuk kuesioner tanpa penahanan dan keputusan DILANJUTKAN.
 * Harus dipanggil di dalam transaksi dengan pemesanan yang sudah dikunci.
 */
class KodeCheckinGenerator
{
    private const MAX_CODE_ATTEMPTS = 10;

    public function terbitkan(PemesananDonor $pemesananTerkunci, string $errorKey): string
    {
        $jadwal = $pemesananTerkunci->jadwalPelayanan;
        $waktuSelesai = CarbonImmutable::parse(
            $jadwal->tanggal->toDateString().' '.$jadwal->jam_selesai,
            'Asia/Jakarta'
        );

        // Pertahanan kedua: kode tidak pernah terbit setelah waktu pelayanan berakhir.
        if (CarbonImmutable::now('Asia/Jakarta')->gt($waktuSelesai)) {
            throw ValidationException::withMessages([
                $errorKey => 'Kode check-in tidak dapat diterbitkan karena waktu pelayanan sudah berakhir.',
            ]);
        }

        for ($attempt = 1; $attempt <= self::MAX_CODE_ATTEMPTS; $attempt++) {
            $candidate = 'UDD-'.strtoupper(bin2hex(random_bytes(6)));

            if (PemesananDonor::query()->where('kode_checkin', $candidate)->exists()) {
                continue;
            }

            try {
                $pemesananTerkunci->update(['kode_checkin' => $candidate]);

                return $candidate;
            } catch (QueryException $exception) {
                if (! $this->isCodeCollision($exception)) {
                    throw $exception;
                }
            }
        }

        throw ValidationException::withMessages([
            $errorKey => 'Kode check-in belum dapat dibuat. Silakan coba lagi.',
        ]);
    }

    private function isCodeCollision(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $message = strtolower($exception->getMessage());

        return ($sqlState === '23000' || $driverCode === 1062 || $driverCode === 19)
            && str_contains($message, 'kode_checkin');
    }
}
