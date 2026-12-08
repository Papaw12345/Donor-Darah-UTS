<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KuesionerPradonasi extends Model
{
    protected $table = 'kuesioner_pradonasi';

    protected $primaryKey = 'id_kuesioner';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'id_pemesanan',
        'waktu_pengisian',
        'waktu_persetujuan',
        'status_tinjauan',
        'id_petugas_peninjau',
        'waktu_tinjauan',
        'alasan_tinjauan',
    ];

    protected function casts(): array
    {
        return [
            'waktu_pengisian' => 'datetime',
            'waktu_persetujuan' => 'datetime',
            'waktu_tinjauan' => 'datetime',
        ];
    }

    public function petugasPeninjau(): BelongsTo
    {
        return $this->belongsTo(Petugas::class, 'id_petugas_peninjau', 'id_petugas');
    }

    public function pemesananDonor(): BelongsTo
    {
        return $this->belongsTo(PemesananDonor::class, 'id_pemesanan', 'id_pemesanan');
    }

    public function jawabanKuesioner(): HasMany
    {
        return $this->hasMany(JawabanKuesioner::class, 'id_kuesioner', 'id_kuesioner');
    }
}
