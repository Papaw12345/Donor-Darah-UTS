<?php

namespace Database\Seeders;

use App\Models\PertanyaanKuesioner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * DRAFT — BELUM DIVALIDASI SECARA KLINIS. Tidak dipanggil oleh DatabaseSeeder.
 *
 * Polaritas "jawaban yang perlu perhatian" untuk Formulir 3.2 Permenkes 91/2015
 * (PDF hlm 277-280): butir "Merasa sehat pada hari ini?" ditahan bila TIDAK, butir lain bila YA.
 * Ini hanya menahan penerbitan kode untuk ditinjau Petugas, bukan keputusan medis.
 *
 * Hanya mengisi pertanyaan bawaan PertanyaanKuesionerSeeder yang dapat diidentifikasi pasti
 * (teks, kategori, dan jenis jawaban sama persis), masih aktif, dan masih BELUM_DIKONFIGURASI.
 * Pertanyaan tambahan Admin, pertanyaan nonaktif, dan konfigurasi yang sudah ditetapkan tidak diubah.
 * Jalankan manual (php artisan db:seed --class=KonfigurasiPemicuDraftSeeder) hanya pada database uji
 * atau setelah matriks pemicu disahkan; jangan pada database operasional.
 */
class KonfigurasiPemicuDraftSeeder extends Seeder
{
    private const TAHAN_JIKA_TIDAK = ['Merasa sehat pada hari ini?'];

    public function run(): void
    {
        DB::transaction(function (): void {
            $dikonfigurasi = 0;

            foreach (PertanyaanKuesionerSeeder::PERTANYAAN_BAWAAN as $item) {
                $pertanyaan = PertanyaanKuesioner::query()
                    ->where('teks_pertanyaan', $item['teks_pertanyaan'])
                    ->where('kategori', $item['kategori'])
                    ->where('jenis_jawaban', 'YA_TIDAK')
                    ->where('status_aktif', true)
                    ->where('konfigurasi_pemicu', 'BELUM_DIKONFIGURASI')
                    ->lockForUpdate()
                    ->first();

                if ($pertanyaan === null) {
                    continue;
                }

                $pertanyaan->update([
                    'konfigurasi_pemicu' => in_array($item['teks_pertanyaan'], self::TAHAN_JIKA_TIDAK, true)
                        ? 'JIKA_TIDAK'
                        : 'JIKA_YA',
                ]);
                $dikonfigurasi++;
            }

            $this->command?->warn("DRAFT: {$dikonfigurasi} pertanyaan bawaan diberi konfigurasi pemicu yang belum divalidasi klinis.");
        });
    }
}
