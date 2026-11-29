<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WilayahAdministrasi extends Model
{
    public const TINGKAT_KELURAHAN = 'KELURAHAN_DESA';

    protected $table = 'wilayah_administrasi';

    protected $primaryKey = 'kode';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['kode', 'nama', 'tingkat', 'kode_induk', 'sumber_data'];

    public function induk(): BelongsTo
    {
        return $this->belongsTo(self::class, 'kode_induk', 'kode');
    }

    /** Rantai [provinsi, kabupaten_kota, kecamatan, kelurahan_desa] berupa model, dari atas ke bawah. */
    public function rantai(): array
    {
        $chain = [];
        for ($node = $this; $node !== null; $node = $node->induk) {
            array_unshift($chain, $node);
        }

        return $chain;
    }
}
