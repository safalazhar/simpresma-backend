<?php

namespace App\Http\Controllers;

use App\Models\BidangLomba;
use App\Models\BidangMataKuliah;
use App\Models\MataKuliah;
use App\Models\MatriksKonversi;
use App\Models\Prodi;
use App\Models\TahapanLomba;
use App\Models\TingkatanLomba;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RefController extends Controller
{
    public function prodi(): JsonResponse
    {
        $data = Prodi::orderBy('id')->get(['id', 'kode', 'singkatan', 'nama']);

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $data,
        ]);
    }

    public function tingkatan(): JsonResponse
    {
        $data = TingkatanLomba::orderBy('urutan')->get(['id', 'nama', 'urutan']);

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $data,
        ]);
    }

    public function tahapan(): JsonResponse
    {
        $data = TahapanLomba::orderBy('urutan')->get(['id', 'kode', 'nama', 'urutan']);

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $data,
        ]);
    }

    public function bidang(): JsonResponse
    {
        $data = BidangLomba::where('is_active', 1)->orderBy('id')->get(['id', 'nama', 'keterangan']);

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $data,
        ]);
    }

    public function matriks(Request $request): JsonResponse
    {
        if ($request->filled('tingkatan_id') && $request->filled('tahapan_id')) {
            $request->validate([
                'tingkatan_id' => 'required|integer|exists:tingkatan_lomba,id',
                'tahapan_id' => 'required|integer|exists:tahapan_lomba,id',
            ]);

            $matriks = MatriksKonversi::with(['tingkatan:id,nama', 'tahapan:id,nama'])
                ->where('tingkatan_id', $request->tingkatan_id)
                ->where('tahapan_id', $request->tahapan_id)
                ->where('is_active', 1)
                ->first();

            return response()->json([
                'success' => true,
                'message' => 'OK',
                'data' => $matriks ? $matriks->toFrontendFormat() : null,
            ]);
        }

        $rows = MatriksKonversi::with(['tingkatan:id,nama,urutan', 'tahapan:id,kode,nama,urutan'])
            ->where('is_active', 1)
            ->orderBy('tingkatan_id')
            ->orderBy('tahapan_id')
            ->get()
            ->map(fn (MatriksKonversi $row) => $row->toFrontendFormat());

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $rows,
        ]);
    }

    public function mataKuliah(Request $request): JsonResponse
    {
        if ($request->filled('bidang_id') && $request->filled('prodi_id')) {
            $request->validate([
                'bidang_id' => 'required|integer|exists:bidang_lomba,id',
                'prodi_id' => 'required|integer|exists:prodi,id',
            ]);

            $mkIds = BidangMataKuliah::where('bidang_id', $request->bidang_id)
                ->where('is_active', 1)
                ->pluck('mata_kuliah_id');

            $data = MataKuliah::with('prodi:id,kode,singkatan,nama')
                ->whereIn('id', $mkIds)
                ->where('prodi_id', $request->prodi_id)
                ->where('is_active', 1)
                ->get(['id', 'prodi_id', 'kode_mk', 'nama_mk', 'sks', 'semester']);

            return response()->json([
                'success' => true,
                'message' => 'OK',
                'data' => $data,
            ]);
        }

        $query = MataKuliah::with('prodi:id,kode,singkatan,nama')->where('is_active', 1);
        if ($request->filled('prodi_id')) {
            $query->where('prodi_id', (int) $request->input('prodi_id'));
        }

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $query->orderBy('prodi_id')->orderBy('kode_mk')->get(),
        ]);
    }

    public function bidangMapping(Request $request): JsonResponse
    {
        $bidangs = BidangLomba::where('is_active', 1)
            ->with(['mataKuliahs' => function ($q) use ($request) {
                $q->wherePivot('is_active', 1)->where('mata_kuliah.is_active', 1);
                if ($request->filled('prodi_id')) {
                    $q->where('mata_kuliah.prodi_id', (int) $request->input('prodi_id'));
                }
                $q->with('prodi:id,singkatan,nama');
            }])
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $bidangs->map(fn (BidangLomba $b) => [
                'id' => $b->id,
                'nama' => $b->nama,
                'keterangan' => $b->keterangan,
                'mata_kuliah' => $b->mataKuliahs->map(fn (MataKuliah $mk) => [
                    'id' => $mk->id,
                    'kode_mk' => $mk->kode_mk,
                    'nama_mk' => $mk->nama_mk,
                    'sks' => $mk->sks,
                    'prodi_id' => $mk->prodi_id,
                    'prodi' => $mk->prodi?->nama,
                ])->values(),
            ]),
        ]);
    }
}
