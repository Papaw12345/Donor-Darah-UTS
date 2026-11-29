<?php

namespace App\Support;

use App\Models\WilayahAdministrasi;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validasi & data pilihan domisili administratif bertingkat (provinsi -> kab/kota -> kecamatan -> kelurahan/desa).
 * Kode tidak pernah ditebak dari alamat teks; yang disimpan hanya kode kelurahan/desa yang dipilih.
 */
class DomisiliWilayah
{
    public const FIELDS = ['kode_provinsi', 'kode_kabupaten_kota', 'kode_kecamatan', 'kode_kelurahan'];

    /** Wajib hanya bila diaktifkan (config udd.domisili_wajib) DAN master kelurahan/desa sudah terisi. */
    public static function wajib(): bool
    {
        return (bool) config('udd.domisili_wajib', false) && self::masterTersedia();
    }

    public static function masterTersedia(): bool
    {
        return WilayahAdministrasi::where('tingkat', WilayahAdministrasi::TINGKAT_KELURAHAN)->exists();
    }

    public static function rules(): array
    {
        // Mode opsional: boleh kosong semua, tetapi bila satu tingkat diisi maka keempatnya wajib (tanpa isian sebagian).
        $dasar = [self::wajib() ? 'required' : 'nullable', 'required_with:'.implode(',', self::FIELDS), 'string', 'max:13'];

        return [
            'kode_provinsi' => $dasar,
            'kode_kabupaten_kota' => $dasar,
            'kode_kecamatan' => $dasar,
            'kode_kelurahan' => [
                ...$dasar,
                Rule::exists('wilayah_administrasi', 'kode')->where('tingkat', WilayahAdministrasi::TINGKAT_KELURAHAN),
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'kode_kelurahan.required' => 'Kelurahan/desa domisili wajib dipilih.',
            'kode_kelurahan.exists' => 'Kelurahan/desa yang dipilih tidak valid.',
        ];
    }

    /** Menolak kombinasi provinsi/kab/kecamatan yang bukan induk sebenarnya dari kelurahan terpilih. */
    public static function assertKonsisten(array $validated): void
    {
        if (empty($validated['kode_kelurahan'])) {
            return; // mode opsional tanpa isian; isian sebagian sudah ditolak rules()
        }

        $rantai = WilayahAdministrasi::findOrFail($validated['kode_kelurahan'])->rantai();
        $kodeRantai = array_map(fn (WilayahAdministrasi $w) => $w->kode, $rantai);

        if (count($kodeRantai) !== 4 || array_values(array_map(fn ($f) => $validated[$f], self::FIELDS)) !== $kodeRantai) {
            throw ValidationException::withMessages([
                'kode_kelurahan' => 'Kombinasi provinsi, kabupaten/kota, kecamatan, dan kelurahan/desa tidak konsisten.',
            ]);
        }
    }

    /** Data untuk form: daftar pilihan setiap tingkat sesuai rantai kelurahan terpilih (jika ada). */
    public static function pilihan(?string $kodeKelurahan): array
    {
        $terpilih = [null, null, null, null];
        $kel = $kodeKelurahan ? WilayahAdministrasi::where('tingkat', WilayahAdministrasi::TINGKAT_KELURAHAN)->find($kodeKelurahan) : null;
        if ($kel) {
            $terpilih = array_map(fn (WilayahAdministrasi $w) => $w->kode, $kel->rantai());
        }

        return [
            'master_tersedia' => self::masterTersedia(),
            'wajib' => self::wajib(),
            'terpilih' => $terpilih,
            'opsi' => [
                self::anak(null),
                $terpilih[0] ? self::anak($terpilih[0]) : collect(),
                $terpilih[1] ? self::anak($terpilih[1]) : collect(),
                $terpilih[2] ? self::anak($terpilih[2]) : collect(),
            ],
        ];
    }

    public static function anak(?string $kodeInduk): Collection
    {
        return WilayahAdministrasi::query()
            ->when($kodeInduk === null, fn ($q) => $q->whereNull('kode_induk')->where('tingkat', 'PROVINSI'))
            ->when($kodeInduk !== null, fn ($q) => $q->where('kode_induk', $kodeInduk))
            ->orderBy('kode')
            ->get(['kode', 'nama']);
    }
}
