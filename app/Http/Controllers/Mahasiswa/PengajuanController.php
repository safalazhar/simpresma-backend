<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Events\PengajuanSubmitted;
use App\Http\Controllers\Controller;
use App\Http\Controllers\DokumenController;
use App\Http\Requests\Mahasiswa\PilihMataKuliahRequest;
use App\Http\Requests\Mahasiswa\RevisiPengajuanRequest;
use App\Http\Requests\Mahasiswa\StorePengajuanRequest;
use App\Models\Pengajuan;
use App\Services\PdfGeneratorService;
use App\Services\PengajuanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PengajuanController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $all = Pengajuan::with([
            'mahasiswa:id,nama,nim_nip',
            'prodi:id,kode,singkatan,nama',
            'bidang:id,nama',
            'tingkatan:id,nama,urutan',
            'tahapan:id,kode,nama,urutan',
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
            'histories',
        ])->where('user_id', $userId)->latest('id')->get();

        $pending = $all->where('status', 'pending')->count();
        $accepted = $all->where('status', 'diterima')->count();
        $convertedDone = $all->filter(fn (Pengajuan $p) => in_array($p->status, ['terkonversi', 'selesai'], true) && ($p->sk_uploaded || $p->status === 'selesai'))->count();
        $waitingSk = $all->filter(fn (Pengajuan $p) => $p->status === 'terkonversi' && !$p->sk_uploaded)->count();
        $rejected = $all->where('status', 'ditolak')->count();

        $activities = $all->take(3)->map(function (Pengajuan $p) {
            if ($p->status === 'terkonversi' && $p->sk_uploaded) {
                return ['title' => 'SK Final Siap Diunduh', 'message' => "SK konversi \"{$p->nama_lomba}\" sudah tersedia."];
            }
            if ($p->status === 'terkonversi') {
                return ['title' => 'Pilihan Mata Kuliah Tersimpan', 'message' => "Tendik telah diberi tahu untuk menyiapkan SK \"{$p->nama_lomba}\"."];
            }
            if ($p->status === 'diterima') {
                return ['title' => 'Pengajuan Disetujui', 'message' => "\"{$p->nama_lomba}\" disetujui. Silakan pilih mata kuliah konversi."];
            }
            if ($p->status === 'ditolak') {
                return ['title' => 'Perlu Perbaikan', 'message' => "\"{$p->nama_lomba}\" dikembalikan: {$p->feedback_verifikator}"];
            }

            return ['title' => 'Pengajuan Diproses', 'message' => "\"{$p->nama_lomba}\" sedang menunggu verifikasi Verifikator."];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'stats' => [
                    'total_pengajuan' => $all->count(),
                    'menunggu_verifikasi' => $pending,
                    'disetujui' => $accepted,
                    'menunggu_sk' => $waitingSk,
                    'selesai_konversi' => $convertedDone,
                    'ditolak' => $rejected,
                ],
                'recent' => $all->take(5)->map->toFrontendFormat()->values(),
                'aktivitas_terbaru' => $activities,
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $baseQuery = Pengajuan::where('user_id', $userId);

        $allCounts = [
            'semua' => (clone $baseQuery)->count(),
            'perlu_tindakan' => (clone $baseQuery)->where('status', 'diterima')->count(),
            'diproses' => (clone $baseQuery)->where('status', 'pending')->count(),
            'disetujui' => (clone $baseQuery)->where('status', 'diterima')->count(),
            'menunggu_sk' => (clone $baseQuery)->where('status', 'terkonversi')->where('sk_uploaded', false)->count(),
            'selesai' => (clone $baseQuery)->where(function ($q) {
                $q->where('status', 'selesai')
                    ->orWhere(fn ($sub) => $sub->where('status', 'terkonversi')->where('sk_uploaded', true));
            })->count(),
            'ditolak' => (clone $baseQuery)->where('status', 'ditolak')->count(),
        ];

        $query = Pengajuan::with([
            'mahasiswa:id,nama,nim_nip',
            'prodi:id,kode,singkatan,nama',
            'bidang:id,nama',
            'tingkatan:id,nama,urutan',
            'tahapan:id,kode,nama,urutan',
            'mataKuliahs:id,kode_mk,nama_mk,sks',
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
            'histories',
        ])->where('user_id', $userId)->latest('id');

        $filter = strtolower(trim((string) $request->query('filter', $request->query('status', 'semua'))));
        if (in_array($filter, ['perlu tindakan', 'perlu_tindakan', 'disetujui', 'diterima'], true)) {
            $query->where('status', 'diterima');
        } elseif (in_array($filter, ['diproses', 'pending'], true)) {
            $query->where('status', 'pending');
        } elseif (in_array($filter, ['selesai'], true)) {
            $query->where(function ($q) {
                $q->where('status', 'selesai')
                    ->orWhere(fn ($sub) => $sub->where('status', 'terkonversi')->where('sk_uploaded', true));
            });
        } elseif (in_array($filter, ['terkonversi'], true)) {
            $query->whereIn('status', ['terkonversi', 'selesai']);
        } elseif ($filter === 'ditolak') {
            $query->where('status', 'ditolak');
        }

        if ($request->filled('q')) {
            $search = trim((string) $request->query('q'));
            $query->where(function ($q) use ($search) {
                $q->where('nama_lomba', 'like', "%{$search}%")
                    ->orWhere('status', 'like', "%{$search}%");
            });
        }

        $pengajuan = $query->paginate((int) $request->query('per_page', 15));

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'items' => collect($pengajuan->items())->map->toFrontendFormat()->values(),
                'counts' => $allCounts,
                'meta' => [
                    'current_page' => $pengajuan->currentPage(),
                    'last_page' => $pengajuan->lastPage(),
                    'per_page' => $pengajuan->perPage(),
                    'total' => $pengajuan->total(),
                ],
            ],
        ]);
    }

    public function store(StorePengajuanRequest $request, PengajuanService $pengajuanService): JsonResponse
    {
        $pengajuan = $pengajuanService->submit($request->validated(), $request->user());
        event(new PengajuanSubmitted($pengajuan));

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan berhasil dikirim dan masuk ke proses verifikasi.',
            'data' => $pengajuan->toFrontendFormat(),
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $pengajuan = Pengajuan::with([
            'mahasiswa:id,nama,nim_nip,email,no_whatsapp',
            'bidang:id,nama',
            'tingkatan:id,nama,urutan',
            'tahapan:id,kode,nama,urutan',
            'prodi:id,kode,singkatan,nama',
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
            'verifikator:id,nama',
            'tendik:id,nama',
            'histories',
        ])->findOrFail($id);

        if ($pengajuan->user_id !== $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Anda tidak berhak melihat pengajuan ini.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $pengajuan->toFrontendFormat(),
        ]);
    }

    public function pilihMataKuliah(PilihMataKuliahRequest $request, int $id, PengajuanService $pengajuanService): JsonResponse
    {
        $pengajuan = Pengajuan::findOrFail($id);
        $validated = $request->validated();
        $inputs = $validated['mata_kuliah_ids'] ?? $validated['mata_kuliah'] ?? [];

        $updated = $pengajuanService->pilihMataKuliah($pengajuan, $request->user(), $inputs);

        return response()->json([
            'success' => true,
            'message' => 'Pilihan mata kuliah berhasil disimpan. Menunggu penerbitan SK.',
            'data' => $updated->toFrontendFormat(),
        ]);
    }

    public function revisi(RevisiPengajuanRequest $request, int $id, PengajuanService $pengajuanService): JsonResponse
    {
        $pengajuan = Pengajuan::findOrFail($id);
        $updated = $pengajuanService->revisi($pengajuan, $request->validated(), $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan berhasil diperbaiki dan dikirim ulang untuk verifikasi.',
            'data' => $updated->toFrontendFormat(),
        ]);
    }

    public function downloadSk(
        Request $request,
        int $id,
        PengajuanService $pengajuanService,
        PdfGeneratorService $pdfService
    ): Response {
        $request->merge(['download' => true]);

        return app(DokumenController::class)->show($request, $id, 'sk', $pengajuanService, $pdfService);
    }
}
