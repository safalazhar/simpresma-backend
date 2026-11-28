<?php

namespace App\Http\Controllers\Verifikator;

use App\Http\Controllers\Controller;
use App\Http\Requests\Verifikator\ApprovePengajuanRequest;
use App\Http\Requests\Verifikator\ProcessPengajuanRequest;
use App\Models\Pengajuan;
use App\Services\PengajuanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PengajuanController extends Controller
{
    public function dashboard(Request $request, PengajuanService $pengajuanService): JsonResponse
    {
        $prodiIds = $pengajuanService->getVerifikatorProdiIds($request->user());

        $all = $prodiIds->isEmpty()
            ? collect()
            : Pengajuan::with([
                'mahasiswa:id,nama,nim_nip,no_whatsapp',
                'prodi:id,kode,singkatan,nama',
                'bidang:id,nama',
                'tingkatan:id,nama,urutan',
                'tahapan:id,kode,nama,urutan',
                'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
                'histories',
            ])->whereIn('prodi_id', $prodiIds)->latest('id')->get();

        $pending = $all->where('status', 'pending')->count();
        $repair = $all->where('status', 'ditolak')->count();
        $verified = $all->filter(fn (Pengajuan $p) => in_array($p->status, ['diterima', 'terkonversi', 'selesai', 'ditolak'], true))->count();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'stats' => [
                    'menunggu_verifikasi' => $pending,
                    'perlu_perbaikan' => $repair,
                    'sudah_diverifikasi' => $verified,
                    'total_prestasi' => $all->count(),
                ],
                'recent' => $all->take(5)->map->toFrontendFormat()->values(),
            ],
        ]);
    }

    public function index(Request $request, PengajuanService $pengajuanService): JsonResponse
    {
        $prodiIds = $pengajuanService->getVerifikatorProdiIds($request->user());

        if ($prodiIds->isEmpty()) {
            return response()->json([
                'success' => true,
                'message' => 'Anda belum memiliki scope prodi verifikator yang aktif.',
                'data' => [
                    'items' => [],
                    'counts' => ['pending' => 0, 'repair' => 0, 'riwayat' => 0, 'total' => 0],
                    'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 15, 'total' => 0],
                ],
            ]);
        }

        $mode = strtolower((string) $request->query('mode', $request->query('status', 'pending')));

        $query = Pengajuan::with([
            'mahasiswa:id,nama,nim_nip,no_whatsapp',
            'prodi:id,kode,singkatan,nama',
            'bidang:id,nama',
            'tingkatan:id,nama,urutan',
            'tahapan:id,kode,nama,urutan',
            'mataKuliahs:id,kode_mk,nama_mk,sks',
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
            'verifikator:id,nama',
            'histories',
        ])
            ->whereIn('prodi_id', $prodiIds)
            ->latest('id');

        if ($mode === 'repair' || $mode === 'perbaikan' || $mode === 'ditolak') {
            $query->where('status', 'ditolak');
        } elseif ($mode === 'riwayat' || $mode === 'history') {
            $query->whereIn('status', ['diterima', 'ditolak', 'terkonversi', 'selesai']);
        } elseif ($mode === 'all') {
            if ($request->filled('include_pending') && !$request->boolean('include_pending')) {
                $query->whereIn('status', ['diterima', 'ditolak', 'terkonversi', 'selesai']);
            }
        } else {
            $query->where('status', $mode === 'pending' ? 'pending' : $mode);
        }

        if ($request->filled('q')) {
            $search = trim((string) $request->query('q'));
            $query->where(function ($q) use ($search) {
                $q->where('nama_lomba', 'like', "%{$search}%")
                    ->orWhereHas('mahasiswa', fn ($m) => $m->where('nama', 'like', "%{$search}%"));
            });
        }

        $pengajuan = $query->paginate((int) $request->query('per_page', 15));

        $pendingCount = Pengajuan::whereIn('prodi_id', $prodiIds)->where('status', 'pending')->count();
        $repairCount = Pengajuan::whereIn('prodi_id', $prodiIds)->where('status', 'ditolak')->count();
        $riwayatCount = Pengajuan::whereIn('prodi_id', $prodiIds)->whereIn('status', ['diterima', 'ditolak', 'terkonversi', 'selesai'])->count();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'items' => collect($pengajuan->items())->map->toFrontendFormat()->values(),
                'counts' => [
                    'pending' => $pendingCount,
                    'repair' => $repairCount,
                    'riwayat' => $riwayatCount,
                    'total' => $pendingCount + $riwayatCount,
                ],
                'meta' => [
                    'current_page' => $pengajuan->currentPage(),
                    'last_page' => $pengajuan->lastPage(),
                    'per_page' => $pengajuan->perPage(),
                    'total' => $pengajuan->total(),
                ],
            ],
        ]);
    }

    public function show(Request $request, int $id, PengajuanService $pengajuanService): JsonResponse
    {
        $pengajuan = Pengajuan::with([
            'mahasiswa:id,nama,nim_nip,email,no_whatsapp',
            'prodi:id,kode,singkatan,nama',
            'bidang:id,nama',
            'tingkatan:id,nama,urutan',
            'tahapan:id,kode,nama,urutan',
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
            'verifikator:id,nama',
            'histories',
        ])->findOrFail($id);

        $pengajuanService->validateVerifikatorScope($request->user(), (int) $pengajuan->prodi_id);

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $pengajuan->toFrontendFormat(),
        ]);
    }

    public function terima(ApprovePengajuanRequest $request, int $id, PengajuanService $pengajuanService): JsonResponse
    {
        $pengajuan = Pengajuan::findOrFail($id);
        $updated = $pengajuanService->terima($pengajuan, $request->user(), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan berhasil disetujui. SKS dan Nilai ditetapkan otomatis berdasarkan matriks konversi.',
            'data' => $updated->toFrontendFormat(),
        ]);
    }

    public function tolak(ProcessPengajuanRequest $request, int $id, PengajuanService $pengajuanService): JsonResponse
    {
        $pengajuan = Pengajuan::findOrFail($id);
        $feedback = $request->validated()['feedback_verifikator'];
        $updated = $pengajuanService->tolak($pengajuan, $request->user(), $feedback);

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan ditolak dan alasan penolakan dicatat untuk mahasiswa.',
            'data' => $updated->toFrontendFormat(),
        ]);
    }
}
