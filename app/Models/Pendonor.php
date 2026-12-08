<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pendonor extends Model
{
    protected $table = 'pendonor';

    protected $primaryKey = 'id_pendonor';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    /** Sama dengan default kolom DB (NULL = domisili belum terpetakan / data lama). */
    protected $attributes = [
        'kode_kelurahan' => null,
    ];

    protected $fillable = [
        'id_akun',
        'id_golongan_darah',
        'nik',
        'nomor_donor',
        'nama_lengkap',
        'jenis_kelamin',
        'tanggal_lahir',
        'tempat_lahir',
        'alamat',
        'kode_kelurahan',
        'nomor_telepon',
        'pekerjaan',
        'alamat_kantor',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_lahir' => 'date',
        ];
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'id_akun', 'id_akun');
    }

    public function golonganDarah(): BelongsTo
    {
        return $this->belongsTo(GolonganDarah::class, 'id_golongan_darah', 'id_golongan_darah');
    }

    public function kelurahan(): BelongsTo
    {
        return $this->belongsTo(WilayahAdministrasi::class, 'kode_kelurahan', 'kode');
    }

    public function pemesananDonor(): HasMany
    {
        return $this->hasMany(PemesananDonor::class, 'id_pendonor', 'id_pendonor');
    }

    public function pemberitahuan(): HasMany
    {
        return $this->hasMany(Pemberitahuan::class, 'id_pendonor', 'id_pendonor');
    }

    // Hanya 4 digit terakhir NIK yang tampil di layar petugas; cukup untuk dicocokkan dengan KTP.
    public function nikTersamar(): string
    {
        return str_repeat('*', max(0, strlen($this->nik) - 4)).substr($this->nik, -4);
    }

    // Riwayat seperti formulir PMI: donor ke berapa, donor terakhir, pernah ditunda/ditolak.
    public function ringkasanRiwayatDonor(): array
    {
        $milikPendonor = fn ($query) => $query->where('id_pendonor', $this->id_pendonor);
        $berhasil = Penyumbangan::query()
            ->whereHas('seleksiDonor.pemesananDonor', $milikPendonor)
            ->where('hasil_penyumbangan', 'BERHASIL');
        $keputusan = SeleksiDonor::query()
            ->whereHas('pemesananDonor', $milikPendonor)
            ->selectRaw('keputusan_seleksi, COUNT(*) AS jumlah')
            ->groupBy('keputusan_seleksi')
            ->pluck('jumlah', 'keputusan_seleksi');
        $terakhir = (clone $berhasil)->max('waktu_pengambilan');

        return [
            'donor_berhasil' => (clone $berhasil)->count(),
            'donor_terakhir' => $terakhir === null ? null : \Carbon\CarbonImmutable::parse($terakhir),
            'ditunda' => (int) ($keputusan['DITUNDA'] ?? 0),
            'ditolak' => (int) ($keputusan['DITOLAK'] ?? 0),
        ];
    }
}
