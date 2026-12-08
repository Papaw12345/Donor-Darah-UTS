<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JenisKomponenDarah extends Model
{
    // Permenkes 91/2015 Lampiran: TC 5 hari (hlm. 113); FFP maks. 2 tahun pada -40 s.d. -64 C (hlm. 120).
    // WB/PRC "sesuai validasi, tergantung antikoagulan" (hlm. 105, 109): CPDA-1 35 hari, SAGM 42 hari.
    // shortcut: angka tetap di kode, bukan kolom master; pindah ke tabel bila UDD punya hasil validasi sendiri.
    public const MASA_SIMPAN_MAKS_HARI = ['WB' => 35, 'PRC' => 42, 'TC' => 5, 'FFP' => 730];

    // Isian awal form; FFP 1 tahun (penyimpanan -30 s.d. -39 C, hlm. 120).
    public const MASA_SIMPAN_AWAL_HARI = ['WB' => 35, 'PRC' => 42, 'TC' => 5, 'FFP' => 365];

    protected $table = 'jenis_komponen_darah';

    protected $primaryKey = 'id_jenis_komponen';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'kode_komponen',
        'nama_komponen',
    ];

    public function unitKomponenDarah(): HasMany
    {
        return $this->hasMany(UnitKomponenDarah::class, 'id_jenis_komponen', 'id_jenis_komponen');
    }

    public function ambangPersediaan(): HasMany
    {
        return $this->hasMany(AmbangPersediaan::class, 'id_jenis_komponen', 'id_jenis_komponen');
    }
}
