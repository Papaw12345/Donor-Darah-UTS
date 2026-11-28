<?php

namespace App\Support;

use App\Models\PertanyaanKuesioner;

/**
 * Aturan penahanan awal kuesioner pradonasi (B2). Hanya menentukan apakah penerbitan kode
 * ditahan untuk ditinjau Petugas; tidak pernah memutuskan kelayakan medis.
 */
class KuesionerPemicu
{
    public const BELUM_DIKONFIGURASI = 'BELUM_DIKONFIGURASI';

    public const KONFIGURASI = [
        'BELUM_DIKONFIGURASI' => 'Belum dikonfigurasi',
        'TIDAK_MEMICU' => 'Tidak memicu penahanan',
        'JIKA_YA' => 'Tahan jika dijawab YA',
        'JIKA_TIDAK' => 'Tahan jika dijawab TIDAK',
        'SELALU' => 'Selalu tahan (jawaban teks)',
    ];

    public const KONFIGURASI_PER_JENIS = [
        'YA_TIDAK' => ['BELUM_DIKONFIGURASI', 'TIDAK_MEMICU', 'JIKA_YA', 'JIKA_TIDAK'],
        'TEKS' => ['BELUM_DIKONFIGURASI', 'TIDAK_MEMICU', 'SELALU'],
    ];

    public const MEMICU = 'MEMICU';

    public const TIDAK_MEMICU = 'TIDAK_MEMICU';

    public const TIDAK_DAPAT_DIEVALUASI = 'TIDAK_DAPAT_DIEVALUASI';

    public const STATUS_TINJAUAN = [
        'TIDAK_PERLU' => 'Tanpa penahanan awal',
        'MENUNGGU_TINJAUAN' => 'Menunggu tinjauan',
        'DILANJUTKAN' => 'Dilanjutkan setelah tinjauan',
        'DITUNDA' => 'Ditunda pada praseleksi',
        'DITOLAK' => 'Ditolak pada praseleksi',
        'KEDALUWARSA' => 'Ditutup: waktu pelayanan berakhir',
        'DIBATALKAN' => 'Dibatalkan',
    ];

    public const KEPUTUSAN_PETUGAS = ['DILANJUTKAN', 'DITUNDA', 'DITOLAK', 'KEDALUWARSA'];

    public const ATRIBUT_TERKUNCI = 'Teks, kategori, jenis jawaban, dan konfigurasi pemicu pertanyaan yang sudah memiliki jawaban tidak dapat diubah. Nonaktifkan pertanyaan ini dan buat pertanyaan baru.';

    public const PESAN_HASIL = [
        'DILANJUTKAN' => 'Hasil tinjauan kuesioner pradonasi: Anda dapat melanjutkan proses donor. Kode check-in sudah tersedia pada agenda donor Anda.',
        'DITUNDA' => 'Hasil tinjauan kuesioner pradonasi: proses donor untuk agenda ini ditunda. Anda dapat mendaftar kembali pada jadwal lain sesuai penjelasan Petugas.',
        'DITOLAK' => 'Hasil tinjauan kuesioner pradonasi: proses donor untuk agenda ini tidak dapat dilanjutkan.',
        'KEDALUWARSA' => 'Tinjauan kuesioner pradonasi tidak selesai sebelum waktu pelayanan berakhir. Silakan mendaftar pada jadwal lain.',
    ];

    public static function isiPemberitahuan(string $keputusan, string $alasan): string
    {
        return self::PESAN_HASIL[$keputusan]."\n\nPenjelasan Petugas: ".$alasan;
    }

    public static function evaluasi(string $konfigurasi, string $jawaban): string
    {
        return match ($konfigurasi) {
            'JIKA_YA' => $jawaban === 'YA' ? self::MEMICU : self::TIDAK_MEMICU,
            'JIKA_TIDAK' => $jawaban === 'TIDAK' ? self::MEMICU : self::TIDAK_MEMICU,
            'SELALU' => self::MEMICU,
            'TIDAK_MEMICU' => self::TIDAK_MEMICU,
            // Fail-safe: pertanyaan tanpa konfigurasi menahan, tetapi tidak dicatat seolah cocok dengan aturan.
            default => self::TIDAK_DAPAT_DIEVALUASI,
        };
    }

    /**
     * @param  iterable<string>  $hasil
     */
    public static function perluDitahan(iterable $hasil): bool
    {
        foreach ($hasil as $item) {
            if ($item !== self::TIDAK_MEMICU) {
                return true;
            }
        }

        return false;
    }

    public static function sesuaiJenis(string $jenisJawaban, string $konfigurasi): bool
    {
        return in_array($konfigurasi, self::KONFIGURASI_PER_JENIS[$jenisJawaban] ?? [], true);
    }

    /**
     * Atribut bermakna pertanyaan yang sudah memiliki jawaban tidak boleh berubah; konfigurasi
     * hanya boleh ditetapkan sekali dari BELUM_DIKONFIGURASI karena jawaban lama tetap ber-snapshot sendiri.
     */
    public static function perubahanTerkunci(PertanyaanKuesioner $pertanyaan, array $baru): bool
    {
        if (! $pertanyaan->jawabanKuesioner()->exists()) {
            return false;
        }

        $konfigurasiLama = $pertanyaan->konfigurasi_pemicu;
        $konfigurasiBaru = $baru['konfigurasi_pemicu'] ?? $konfigurasiLama;

        return $pertanyaan->teks_pertanyaan !== $baru['teks_pertanyaan']
            || ($pertanyaan->kategori ?? null) !== ($baru['kategori'] ?? null)
            || $pertanyaan->jenis_jawaban !== $baru['jenis_jawaban']
            || ($konfigurasiBaru !== $konfigurasiLama && $konfigurasiLama !== self::BELUM_DIKONFIGURASI);
    }
}
