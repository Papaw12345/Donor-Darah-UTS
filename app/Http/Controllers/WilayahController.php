<?php

namespace App\Http\Controllers;

use App\Support\DomisiliWilayah;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Endpoint baca-saja data master wilayah publik untuk pilihan bertingkat di form. */
class WilayahController extends Controller
{
    public function anak(Request $request): JsonResponse
    {
        $validated = $request->validate(['induk' => ['nullable', 'string', 'max:13']]);

        return response()->json(
            DomisiliWilayah::anak($validated['induk'] ?? null)->map(fn ($w) => ['kode' => $w->kode, 'nama' => $w->nama])->values()
        );
    }
}
