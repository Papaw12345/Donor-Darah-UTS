<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\GolonganDarah;
use App\Models\JadwalPelayanan;
use App\Models\JenisKomponenDarah;
use App\Models\PemesananDonor;
use App\Models\Pendonor;
use App\Models\Penyumbangan;
use App\Models\Petugas;
use App\Models\SeleksiDonor;
use App\Models\UnitKomponenDarah;
use App\Support\PersediaanDarahQuery;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * T-F3-8 (PoC): snapshot F3 "as-of akhir hari" (SQL yang sama dengan tr_f3_snapshot.ktr) harus SAMA dengan
 * method Laravel asli PersediaanDarahQuery::countsByCombinationQuery() untuk tanggal berjalan, bila tidak ada
 * peristiwa sesudah waktu observasi. Data SINTETIS. Hanya bermakna di MySQL (fungsi TIMESTAMP); di SQLite dilewati.
 */
class TF38PersediaanSnapshotEquivalenceTest extends TestCase
{
    use RefreshDatabase;

    private const ACUAN = '2026-11-28';

    public function test_f3_asof_snapshot_equals_laravel_persediaan_query_for_current_date(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('T-F3-8 memakai SQL as-of MySQL; dijalankan dengan phpunit.mysql-g2.xml.');
        }

        // Jam aplikasi diset lewat time travel Laravel (jam sistem komputer tidak diubah): 28-11-2026 23:30 WIB.
        $this->travelTo(CarbonImmutable::parse('2026-11-28 23:30:00', 'Asia/Jakarta'));

        $prc = JenisKomponenDarah::create(['kode_komponen' => 'PRC', 'nama_komponen' => 'Packed Red Cell']);
        $tc = JenisKomponenDarah::create(['kode_komponen' => 'TC', 'nama_komponen' => 'Thrombocyte Concentrate']);
        $aPos = GolonganDarah::create(['abo' => 'A', 'rhesus' => 'POSITIF']);
        $oNeg = GolonganDarah::create(['abo' => 'O', 'rhesus' => 'NEGATIF']);
        $w = $this->workflow();

        // [komponen, golongan, status, lulus, distribusi, kedaluwarsa]  -> kontribusi pada acuan 28-11
        $fixture = [
            [$prc, $aPos, 'TERSEDIA', '2026-11-20 10:00:00', null, '2026-12-20'],                    // 1 tersedia
            [$prc, $aPos, 'TERSEDIA', '2026-11-28 15:00:00', null, '2026-11-28'],                    // 1 lulus hari kedaluwarsa
            [$prc, $aPos, 'TERSEDIA', '2026-11-01 10:00:00', null, '2026-11-27'],                    // 0 kedaluwarsa
            [$prc, $aPos, 'DITOLAK', '2026-11-28 09:00:00', null, '2026-12-20'],                     // 0 ditolak
            [$prc, $aPos, 'DIDISTRIBUSIKAN', '2026-11-20 10:00:00', '2026-11-28 11:00:00', '2026-12-20'], // 0 sudah didistribusikan
            [$prc, $aPos, 'MENUNGGU_PELULUSAN', null, null, '2026-12-20'],                           // 0 belum lulus
            [$tc, $oNeg, 'TERSEDIA', '2026-11-27 10:00:00', null, '2026-11-30'],                     // 1
            [$tc, $oNeg, 'TERSEDIA', '2026-11-10 10:00:00', null, '2026-11-15'],                     // 0 kedaluwarsa
        ];
        foreach ($fixture as $i => [$k, $g, $status, $lulus, $dist, $kdl]) {
            UnitKomponenDarah::create([
                'nomor_unit' => 'TF38-'.$i, 'id_penyumbangan' => $w['donation']->id_penyumbangan,
                'id_jenis_komponen' => $k->id_jenis_komponen, 'id_golongan_darah' => $g->id_golongan_darah,
                'id_petugas_pencatat' => $w['petugas']->id_petugas, 'id_petugas_pelulus' => $lulus ? $w['petugas']->id_petugas : null,
                'tanggal_pembuatan' => '2026-11-01', 'tanggal_kedaluwarsa' => $kdl, 'waktu_pelulusan' => $lulus,
                'status_unit' => $status, 'catatan_pelulusan' => null, 'waktu_distribusi' => $dist,
            ]);
        }

        $laravel = (new PersediaanDarahQuery)->countsByCombinationQuery(self::ACUAN)->get()
            ->mapWithKeys(fn ($r) => [$r->id_jenis_komponen.'|'.$r->id_golongan_darah => (int) $r->jumlah_persediaan])
            ->sortKeys()->all();

        // SQL as-of yang sama dengan langkah 'stok as-of' di tr_f3_snapshot.ktr (subquery stok).
        $asof = collect(DB::select("
            SELECT u.id_jenis_komponen, u.id_golongan_darah, COUNT(*) AS stok
            FROM unit_komponen_darah u
            WHERE u.status_unit IN ('TERSEDIA','DIDISTRIBUSIKAN')
              AND u.waktu_pelulusan <= TIMESTAMP(DATE(?), '23:59:59')
              AND DATE(u.waktu_pelulusan) <= u.tanggal_kedaluwarsa
              AND (u.waktu_distribusi IS NULL OR u.waktu_distribusi > TIMESTAMP(DATE(?), '23:59:59'))
              AND u.tanggal_kedaluwarsa >= DATE(?)
            GROUP BY u.id_jenis_komponen, u.id_golongan_darah", [self::ACUAN, self::ACUAN, self::ACUAN]))
            ->mapWithKeys(fn ($r) => [$r->id_jenis_komponen.'|'.$r->id_golongan_darah => (int) $r->stok])
            ->sortKeys()->all();

        $harapan = [
            $prc->id_jenis_komponen.'|'.$aPos->id_golongan_darah => 2,
            $tc->id_jenis_komponen.'|'.$oNeg->id_golongan_darah => 1,
        ];
        ksort($harapan);

        $this->assertSame($harapan, $laravel, 'Method Laravel PersediaanDarahQuery');
        $this->assertSame($harapan, $asof, 'SQL as-of F3');
        $this->assertSame($laravel, $asof, 'T-F3-8: snapshot as-of == aturan Laravel pada tanggal berjalan');
    }

    private function workflow(): array
    {
        $akunP = Akun::create(['email' => 'tf38-petugas@contoh.test', 'password_hash' => 'x', 'peran' => 'PETUGAS', 'status_akun' => 'AKTIF']);
        $petugas = Petugas::create(['id_akun' => $akunP->id_akun, 'nomor_petugas' => 'TF38-P', 'nama_petugas' => 'Petugas Sintetis']);
        $akun = Akun::create(['email' => 'tf38-donor@contoh.test', 'password_hash' => 'x', 'peran' => 'PENDONOR', 'status_akun' => 'AKTIF']);
        $donor = Pendonor::create(['id_akun' => $akun->id_akun, 'nik' => '9999000000003801', 'nama_lengkap' => 'DATA SINTETIS TF38',
            'jenis_kelamin' => 'LAKI_LAKI', 'tanggal_lahir' => '1990-01-01', 'tempat_lahir' => 'Kota Uji', 'alamat' => 'Jl. Uji', 'nomor_telepon' => '081200003801']);
        $jadwal = JadwalPelayanan::create(['tanggal' => '2026-11-01', 'jam_mulai' => '08:00', 'jam_selesai' => '10:00', 'kapasitas' => 5, 'status_jadwal' => 'DITUTUP']);
        $pm = PemesananDonor::create(['id_pendonor' => $donor->id_pendonor, 'id_jadwal' => $jadwal->id_jadwal, 'waktu_pemesanan' => '2026-10-30 07:00:00',
            'waktu_checkin' => '2026-11-01 08:00:00', 'status_pemesanan' => 'SELESAI']);
        $sel = SeleksiDonor::create(['id_pemesanan' => $pm->id_pemesanan, 'id_petugas' => $petugas->id_petugas, 'waktu_seleksi' => '2026-11-01 08:30:00',
            'berat_badan' => 60, 'tekanan_sistolik' => 120, 'tekanan_diastolik' => 80, 'denyut_nadi' => 72, 'suhu_tubuh' => 36.5, 'kadar_hb' => 13.5,
            'keputusan_seleksi' => 'LAYAK']);
        $don = Penyumbangan::create(['id_seleksi' => $sel->id_seleksi, 'id_petugas_pencatat' => $petugas->id_petugas, 'waktu_pengambilan' => '2026-11-01 09:00:00',
            'volume_ml' => 350, 'hasil_penyumbangan' => 'BERHASIL']);

        return ['petugas' => $petugas, 'donation' => $don];
    }
}
