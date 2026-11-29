<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\JadwalPelayanan;
use App\Models\JawabanKuesioner;
use App\Models\KuesionerPradonasi;
use App\Models\PemesananDonor;
use App\Models\Pendonor;
use App\Models\PertanyaanKuesioner;
use Database\Seeders\KonfigurasiPemicuDraftSeeder;
use Database\Seeders\PertanyaanKuesionerSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class KuesionerPemicuMigrationSeederTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION_S2 = 'migrations/2026_11_28_000002_add_dihentikan_praseleksi_to_status_pemesanan.php';

    public function test_seeder_creates_questions_without_activating_unvalidated_trigger_rules(): void
    {
        $this->seed(PertanyaanKuesionerSeeder::class);

        $this->assertSame(41, PertanyaanKuesioner::query()->where('status_aktif', true)->count());
        $this->assertSame(41, PertanyaanKuesioner::query()->where('konfigurasi_pemicu', 'BELUM_DIKONFIGURASI')->count());
    }

    public function test_seeder_refuses_to_change_meaning_of_answered_question_and_rolls_back(): void
    {
        $this->seed(PertanyaanKuesionerSeeder::class);
        $answered = PertanyaanKuesioner::query()->where('urutan', 30)->firstOrFail();
        $unanswered = PertanyaanKuesioner::query()->where('urutan', 31)->firstOrFail();
        // Simulasi data tersimpan yang konteks waktunya berbeda dari seeder (mis. riwayat redaksi lama).
        $answered->update(['kategori' => 'Tahun 1977 hingga sekarang']);
        $unanswered->update(['kategori' => 'Tahun 1977 hingga sekarang']);
        $this->answer($answered);
        $before = PertanyaanKuesioner::query()->orderBy('id_pertanyaan')->get()->map->getAttributes()->all();

        try {
            $this->seed(PertanyaanKuesionerSeeder::class);
            $this->fail('Seeder tidak boleh mengubah kategori pertanyaan yang sudah memiliki jawaban.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString("pertanyaan #{$answered->id_pertanyaan} sudah memiliki jawaban", $exception->getMessage());
        }

        $this->assertEquals($before, PertanyaanKuesioner::query()->orderBy('id_pertanyaan')->get()->map->getAttributes()->all());

        $answered->jawabanKuesioner()->delete();
        $this->seed(PertanyaanKuesionerSeeder::class);
        $this->assertSame('Tahun 1997 hingga sekarang', $answered->fresh()->kategori);
        $this->assertSame('Tahun 1997 hingga sekarang', $unanswered->fresh()->kategori);
    }

    public function test_seeder_does_not_deactivate_or_change_admin_questions(): void
    {
        $adminActive = PertanyaanKuesioner::create([
            'teks_pertanyaan' => 'Pertanyaan tambahan Admin (sintetis)',
            'kategori' => 'Tambahan',
            'jenis_jawaban' => 'YA_TIDAK',
            'urutan' => 100,
            'status_aktif' => true,
            'konfigurasi_pemicu' => 'TIDAK_MEMICU',
        ])->fresh();
        $adminInactive = PertanyaanKuesioner::create([
            'teks_pertanyaan' => 'Pertanyaan Admin nonaktif (sintetis)',
            'kategori' => null,
            'jenis_jawaban' => 'TEKS',
            'urutan' => 101,
            'status_aktif' => false,
        ])->fresh();

        $this->seed(PertanyaanKuesionerSeeder::class);
        $this->seed(PertanyaanKuesionerSeeder::class);

        $this->assertEquals($adminActive->getAttributes(), $adminActive->fresh()->getAttributes());
        $this->assertEquals($adminInactive->getAttributes(), $adminInactive->fresh()->getAttributes());
        $this->assertSame(42, PertanyaanKuesioner::query()->where('status_aktif', true)->count());
        $this->assertSame(43, PertanyaanKuesioner::query()->count());
    }

    public function test_draft_seeder_only_configures_identified_active_builtin_questions(): void
    {
        $this->seed(PertanyaanKuesionerSeeder::class);
        $alreadyConfigured = PertanyaanKuesioner::query()->where('urutan', 2)->firstOrFail();
        $alreadyConfigured->update(['konfigurasi_pemicu' => 'TIDAK_MEMICU']);
        $builtinInactive = PertanyaanKuesioner::query()->where('urutan', 3)->firstOrFail();
        $builtinInactive->update(['status_aktif' => false]);
        $builtinChangedCategory = PertanyaanKuesioner::query()->where('urutan', 4)->firstOrFail();
        $builtinChangedCategory->update(['kategori' => 'Kategori lain (bukan bawaan)']);
        $adminYesNo = PertanyaanKuesioner::create([
            'teks_pertanyaan' => 'Pertanyaan Admin YA/TIDAK belum dikonfigurasi (sintetis)',
            'kategori' => null,
            'jenis_jawaban' => 'YA_TIDAK',
            'urutan' => 100,
            'status_aktif' => true,
        ]);
        $adminInactive = PertanyaanKuesioner::create([
            'teks_pertanyaan' => 'Pertanyaan Admin nonaktif belum dikonfigurasi (sintetis)',
            'kategori' => null,
            'jenis_jawaban' => 'YA_TIDAK',
            'urutan' => 101,
            'status_aktif' => false,
        ]);

        $this->seed(KonfigurasiPemicuDraftSeeder::class);

        $this->assertSame('JIKA_TIDAK', PertanyaanKuesioner::query()->where('teks_pertanyaan', 'Merasa sehat pada hari ini?')->value('konfigurasi_pemicu'));
        $this->assertSame('TIDAK_MEMICU', $alreadyConfigured->fresh()->konfigurasi_pemicu);
        foreach ([$builtinInactive, $builtinChangedCategory, $adminYesNo, $adminInactive] as $untouched) {
            $this->assertSame('BELUM_DIKONFIGURASI', $untouched->fresh()->konfigurasi_pemicu, $untouched->teks_pertanyaan);
        }
        $this->assertSame(37, PertanyaanKuesioner::query()->where('konfigurasi_pemicu', 'JIKA_YA')->count());
    }

    public function test_status_enum_rollback_is_fail_closed_while_stopped_bookings_exist(): void
    {
        $migration = require database_path(self::MIGRATION_S2);
        $booking = $this->booking('DIHENTIKAN_PRASELEKSI');
        $before = DB::table('pemesanan_donor')->get()->map(fn ($row) => (array) $row)->all();

        try {
            $migration->down();
            $this->fail('Rollback harus ditolak selama ada status DIHENTIKAN_PRASELEKSI.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('1 pemesanan berstatus DIHENTIKAN_PRASELEKSI', $exception->getMessage());
        }

        $this->assertSame($before, DB::table('pemesanan_donor')->get()->map(fn ($row) => (array) $row)->all());
        $this->assertSame('DIHENTIKAN_PRASELEKSI', $booking->fresh()->status_pemesanan);
    }

    public function test_status_enum_down_and_up_round_trip_preserves_rows_and_constraint(): void
    {
        $migration = require database_path(self::MIGRATION_S2);
        $kept = $this->booking('TIDAK_HADIR');

        $migration->down();
        $this->assertSame('TIDAK_HADIR', $kept->fresh()->status_pemesanan);

        try {
            DB::table('pemesanan_donor')->where('id_pemesanan', $kept->id_pemesanan)
                ->update(['status_pemesanan' => 'DIHENTIKAN_PRASELEKSI']);
            $this->fail('Setelah rollback, nilai DIHENTIKAN_PRASELEKSI harus ditolak.');
        } catch (QueryException) {
            $this->assertSame('TIDAK_HADIR', $kept->fresh()->status_pemesanan);
        }

        $migration->up();
        DB::table('pemesanan_donor')->where('id_pemesanan', $kept->id_pemesanan)
            ->update(['status_pemesanan' => 'DIHENTIKAN_PRASELEKSI']);
        $this->assertSame('DIHENTIKAN_PRASELEKSI', $kept->fresh()->status_pemesanan);

        try {
            DB::table('pemesanan_donor')->where('id_pemesanan', $kept->id_pemesanan)
                ->update(['status_pemesanan' => 'STATUS_ASING']);
            $this->fail('Nilai di luar ENUM harus ditolak.');
        } catch (QueryException) {
            $this->assertSame('DIHENTIKAN_PRASELEKSI', $kept->fresh()->status_pemesanan);
        }

        $this->assertSame([], $this->pelanggaranForeignKey());
    }

    /** Baris anak yang merujuk induk yang tidak ada. SQLite: PRAGMA foreign_key_check; MySQL: cek setiap FK dari information_schema. */
    private function pelanggaranForeignKey(): array
    {
        if (DB::getDriverName() === 'sqlite') {
            return DB::select('PRAGMA foreign_key_check');
        }
        $pelanggaran = [];
        $fks = DB::select('SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS rt, REFERENCED_COLUMN_NAME AS rc
            FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL');
        $this->assertNotEmpty($fks, 'MySQL harus mempunyai foreign key untuk diperiksa');
        foreach ($fks as $fk) {
            $n = DB::table($fk->t.' as anak')->leftJoin($fk->rt.' as induk', 'anak.'.$fk->c, '=', 'induk.'.$fk->rc)
                ->whereNotNull('anak.'.$fk->c)->whereNull('induk.'.$fk->rc)->count();
            if ($n > 0) {
                $pelanggaran[] = "{$fk->t}.{$fk->c} -> {$fk->rt}.{$fk->rc}: {$n}";
            }
        }

        return $pelanggaran;
    }

    private function answer(PertanyaanKuesioner $question): void
    {
        $booking = $this->booking('TERJADWAL');
        $questionnaire = KuesionerPradonasi::create([
            'id_pemesanan' => $booking->id_pemesanan,
            'waktu_pengisian' => now(),
        ]);
        JawabanKuesioner::create([
            'id_kuesioner' => $questionnaire->id_kuesioner,
            'id_pertanyaan' => $question->id_pertanyaan,
            'jawaban' => 'TIDAK',
        ]);
    }

    private function booking(string $status): PemesananDonor
    {
        static $number = 0;
        $number++;
        $account = Akun::create([
            'email' => "migrasi-{$number}@example.test",
            'password_hash' => 'test-hash',
            'peran' => 'PENDONOR',
            'status_akun' => 'AKTIF',
        ]);
        $donor = Pendonor::create([
            'id_akun' => $account->id_akun,
            'id_golongan_darah' => null,
            'nik' => str_pad((string) $account->id_akun, 16, '8', STR_PAD_LEFT),
            'nomor_donor' => null,
            'nama_lengkap' => 'Pendonor Migrasi '.$account->id_akun,
            'jenis_kelamin' => 'PEREMPUAN',
            'tanggal_lahir' => '1992-02-02',
            'tempat_lahir' => 'Kota Uji',
            'alamat' => 'Alamat sintetis',
            'nomor_telepon' => '0811111'.str_pad((string) $account->id_akun, 5, '0', STR_PAD_LEFT),
        ]);
        $schedule = JadwalPelayanan::create([
            'tanggal' => '2026-09-15',
            'jam_mulai' => '08:00',
            'jam_selesai' => '17:00',
            'kapasitas' => 10,
            'status_jadwal' => 'DIBUKA',
        ]);

        return PemesananDonor::create([
            'id_pendonor' => $donor->id_pendonor,
            'id_jadwal' => $schedule->id_jadwal,
            'waktu_pemesanan' => now(),
            'kode_checkin' => null,
            'waktu_checkin' => null,
            'status_pemesanan' => $status,
        ]);
    }
}
