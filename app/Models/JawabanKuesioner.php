<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class JawabanKuesioner extends Model
{
    private const SNAPSHOT_COLUMNS = [
        'hasil_evaluasi_pemicu',
        'konfigurasi_pemicu_saat_kirim',
    ];

    protected $table = 'jawaban_kuesioner';

    protected $primaryKey = 'id_jawaban';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'id_kuesioner',
        'id_pertanyaan',
        'jawaban',
        'hasil_evaluasi_pemicu',
        'konfigurasi_pemicu_saat_kirim',
    ];

    protected static function booted(): void
    {
        // Snapshot evaluasi hanya ditulis saat INSERT agar aturan yang berlaku saat kirim tetap terlacak.
        // Batas: guard ini hanya berlaku untuk update melalui instance model. Mass update lewat Query Builder
        // (JawabanKuesioner::query()->update(), DB::table()) dan SQL langsung TIDAK memicu event ini, dan
        // tidak ada trigger/constraint database yang mencegahnya. Kode aplikasi tidak boleh memakai mass update
        // pada tabel ini.
        static::updating(function (JawabanKuesioner $jawaban): void {
            if ($jawaban->isDirty(self::SNAPSHOT_COLUMNS)) {
                throw new LogicException('Snapshot evaluasi pemicu tidak boleh diubah setelah tersimpan.');
            }
        });
    }

    public function kuesionerPradonasi(): BelongsTo
    {
        return $this->belongsTo(KuesionerPradonasi::class, 'id_kuesioner', 'id_kuesioner');
    }

    public function pertanyaanKuesioner(): BelongsTo
    {
        return $this->belongsTo(PertanyaanKuesioner::class, 'id_pertanyaan', 'id_pertanyaan');
    }
}
