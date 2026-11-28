<?php

namespace App\Http\Controllers\Wadek;

use App\Http\Controllers\Controller;
use App\Models\MatriksKonversi;
use Illuminate\Http\JsonResponse;

class MatriksController extends Controller
{
    public function index(): JsonResponse
    {
        $matriks = MatriksKonversi::with([
            'tingkatan:id,nama,urutan',
            'tahapan:id,kode,nama,urutan',
            'updatedBy:id,nama',
        ])
            ->orderBy('tingkatan_id')
            ->orderBy('tahapan_id')
            ->get()
            ->map(fn (MatriksKonversi $row) => $row->toFrontendFormat());

        return response()->json([
            'success' => true,
            'message' => 'OK (Read-only: pengelolaan Master Data SKS & Nilai berada pada Verifikator)',
            'data' => $matriks,
        ]);
    }
}
