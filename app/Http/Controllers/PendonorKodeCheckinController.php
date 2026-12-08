<?php

namespace App\Http\Controllers;

use App\Models\PemesananDonor;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PendonorKodeCheckinController extends Controller
{
    public function show(Request $request, string $pemesanan): View
    {
        $pendonor = $request->user()
            ->pendonor()
            ->firstOrFail();

        $pemesananMilikPendonor = PemesananDonor::query()
            ->whereKey($pemesanan)
            ->where('id_pendonor', $pendonor->id_pendonor)
            ->with(['jadwalPelayanan', 'kuesionerPradonasi'])
            ->firstOrFail();

        $statusTinjauan = $pemesananMilikPendonor->kuesionerPradonasi?->status_tinjauan;

        $pesanTidakTersedia = $pemesananMilikPendonor->kode_checkin === null
            ? match (true) {
                $statusTinjauan === 'MENUNGGU_TINJAUAN' => 'Kuesioner Anda sedang menunggu tinjauan Petugas. Kode check-in akan tersedia setelah tinjauan selesai.',
                in_array($statusTinjauan, ['DITUNDA', 'DITOLAK', 'KEDALUWARSA'], true) => 'Proses donor untuk pendaftaran ini dihentikan setelah tinjauan kuesioner. Penjelasan Petugas tersedia di menu Pemberitahuan.',
                default => 'Kode Check-in belum tersedia untuk pendaftaran donor ini.',
            }
            : null;

        return view('pendonor.kode-checkin', [
            'pemesanan' => $pemesananMilikPendonor,
            'pesanTidakTersedia' => $pesanTidakTersedia,
        ]);
    }

}
