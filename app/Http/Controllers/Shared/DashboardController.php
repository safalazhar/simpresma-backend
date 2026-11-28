<?php

namespace App\Http\Controllers\Shared;

use App\Http\Controllers\Controller;
use App\Models\Pengajuan;
use App\Models\Prodi;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function statistik(): JsonResponse
    {
        $prodis = Prodi::orderBy('id')->get();
        $grandTotal = Pengajuan::count();

        $countPerProdi = Pengajuan::selectRaw('prodi_id, COUNT(*) as total')
            ->groupBy('prodi_id')
            ->pluck('total', 'prodi_id');

        $statusPerProdi = Pengajuan::selectRaw('prodi_id, status, COUNT(*) as total')
            ->groupBy('prodi_id', 'status')
            ->get()
            ->groupBy('prodi_id');

        $data = $prodis->map(function (Prodi $prodi) use ($countPerProdi, $statusPerProdi, $grandTotal) {
            $total = (int) ($countPerProdi[$prodi->id] ?? 0);
            $persentase = $grandTotal > 0 ? round(($total / $grandTotal) * 100, 2) : 0.0;
            $statusRows = $statusPerProdi->get($prodi->id, collect());
            $byStatus = $statusRows->pluck('total', 'status')->toArray();

            return [
                'prodi_id' => $prodi->id,
                'prodi' => $prodi->singkatan,
                'nama_prodi' => $prodi->nama,
                'total' => $total,
                'persentase' => $persentase,
                'by_status' => [
                    'pending' => (int) ($byStatus['pending'] ?? 0),
                    'diterima' => (int) ($byStatus['diterima'] ?? 0),
                    'ditolak' => (int) ($byStatus['ditolak'] ?? 0),
                    'terkonversi' => (int) ($byStatus['terkonversi'] ?? 0),
                    'selesai' => (int) ($byStatus['selesai'] ?? 0),
                ],
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'grand_total' => $grandTotal,
                'per_prodi' => $data,
            ],
        ]);
    }
}
