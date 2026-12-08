<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\JadwalPelayanan;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// S4: CHECK di level DB (MySQL 8.4 menegakkan CHECK; di SQLite test CHECK di-skip).
// S5: jadwal kembar (tanggal, jam_mulai) ditolak di form admin.
class S4S5ConstraintTest extends TestCase
{
    use RefreshDatabase;

    private function jadwal(array $ubah = []): JadwalPelayanan
    {
        return JadwalPelayanan::create(array_merge([
            'tanggal' => '2026-12-20', 'jam_mulai' => '08:00', 'jam_selesai' => '12:00', 'kapasitas' => 20, 'status_jadwal' => 'DIBUKA',
        ], $ubah));
    }

    private function admin(): Akun
    {
        return Akun::create(['email' => 'admin-s5@example.test', 'password_hash' => 'x', 'peran' => 'ADMIN', 'status_akun' => 'AKTIF']);
    }

    public function test_form_admin_menolak_jadwal_kembar_tanpa_error_500(): void
    {
        $lama = $this->jadwal();
        $data = ['tanggal' => '2026-12-20', 'jam_mulai' => '08:00', 'jam_selesai' => '10:00', 'kapasitas' => 5, 'status_jadwal' => 'DIBUKA'];
        $pesan = ['jam_mulai' => 'Jadwal pada tanggal dan jam mulai ini sudah ada.'];

        $this->actingAs($this->admin())->post(route('admin.jadwal.store'), $data)->assertSessionHasErrors($pesan);
        $this->assertDatabaseCount('jadwal_pelayanan', 1);

        // Mengubah jadwal itu sendiri tetap boleh.
        $this->put(route('admin.jadwal.update', $lama), $data)->assertSessionHasNoErrors();
        $this->assertSame(5, $lama->fresh()->kapasitas);

        $lain = $this->jadwal(['jam_mulai' => '13:00', 'jam_selesai' => '15:00']);
        $this->put(route('admin.jadwal.update', $lain), $data)->assertSessionHasErrors($pesan);
    }

    public function test_mysql_menegakkan_check(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('CHECK hanya dipasang di MySQL.');
        }

        $jadwal = $this->jadwal();
        $gagal = [
            fn () => DB::table('jadwal_pelayanan')->where('id_jadwal', $jadwal->id_jadwal)->update(['kapasitas' => 0]),
            fn () => DB::table('jadwal_pelayanan')->where('id_jadwal', $jadwal->id_jadwal)->update(['jam_selesai' => '07:00']),
        ];
        foreach ($gagal as $i => $aksi) {
            try {
                $aksi();
                $this->fail("Aksi {$i} seharusnya ditolak CHECK.");
            } catch (QueryException $e) {
                $this->assertStringContainsString('3819', $e->getMessage());
            }
        }

        $nama = DB::table('information_schema.CHECK_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('CONSTRAINT_NAME', 'like', 'chk_%')
            ->pluck('CONSTRAINT_NAME')->sort()->values()->all();
        $this->assertSame([
            'chk_ambang_jumlah_minimum', 'chk_jadwal_jam', 'chk_jadwal_kapasitas', 'chk_penyumbangan_volume',
            'chk_seleksi_nilai', 'chk_unit_tanggal',
        ], $nama);
    }
}
