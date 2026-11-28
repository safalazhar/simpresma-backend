<?php

namespace App\Http\Controllers\Tendik;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tendik\FinalisasiPengajuanRequest;
use App\Http\Requests\Tendik\UploadSkRequest;
use App\Models\Pengajuan;
use App\Models\Prodi;
use App\Services\PengajuanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PengajuanController extends Controller
{
    public function dashboard(): JsonResponse
    {
        $all = Pengajuan::with([
            'mahasiswa:id,nama,nim_nip',
            'prodi:id,kode,singkatan,nama',
            'bidang:id,nama',
            'tingkatan:id,nama,urutan',
            'tahapan:id,kode,nama,urutan',
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
            'histories',
        ])->whereIn('status', ['terkonversi', 'diterima', 'selesai'])->latest('id')->get();

        $siapSk = $all->filter(fn (Pengajuan $p) => in_array($p->status, ['terkonversi', 'diterima'], true) && !$p->sk_uploaded)->count();
        $skUploaded = $all->filter(fn (Pengajuan $p) => $p->sk_uploaded || $p->status === 'selesai')->count();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'stats' => [
                    'siap_dibuatkan_sk' => $siapSk,
                    'sk_terunggah' => $skUploaded,
                    'konversi_read_only' => $all->whereIn('status', ['terkonversi', 'selesai'])->count(),
                    'program_studi' => Prodi::count(),
                ],
                'recent' => $all->take(5)->map->toFrontendFormat()->values(),
            ],
        ]);
    }

    public function monitoring(): JsonResponse
    {
        $rows = Pengajuan::with([
            'mahasiswa:id,nama,nim_nip',
            'prodi:id,kode,singkatan,nama',
            'bidang:id,nama',
            'tingkatan:id,nama,urutan',
            'tahapan:id,kode,nama,urutan',
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
            'histories',
        ])->whereIn('status', ['terkonversi', 'selesai'])->latest('id')->get();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'stats' => [
                    'menunggu_sk' => $rows->filter(fn (Pengajuan $p) => !$p->sk_uploaded && $p->status !== 'selesai')->count(),
                    'sk_terunggah' => $rows->filter(fn (Pengajuan $p) => $p->sk_uploaded || $p->status === 'selesai')->count(),
                    'total_pengajuan' => $rows->count(),
                ],
                'items' => $rows->map->toFrontendFormat()->values(),
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $status = strtolower((string) $request->query('status', 'terkonversi'));

        $query = Pengajuan::with([
            'mahasiswa:id,nama,nim_nip,no_whatsapp',
            'prodi:id,kode,singkatan,nama',
            'bidang:id,nama',
            'tingkatan:id,nama,urutan',
            'tahapan:id,kode,nama,urutan',
            'verifikator:id,nama',
            'mataKuliahs:id,kode_mk,nama_mk,sks',
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
            'histories',
        ])->latest('id');

        if ($status === 'riwayat' || $status === 'history' || $status === 'selesai') {
            $query->where(function ($q) {
                $q->where('status', 'selesai')
                    ->orWhere(fn ($sub) => $sub->where('status', 'terkonversi')->where('sk_uploaded', true));
            });
        } elseif ($status === 'all') {
            $query->whereIn('status', ['diterima', 'terkonversi', 'selesai']);
        } elseif ($status === 'terkonversi') {
            $query->whereIn('status', ['terkonversi', 'selesai']);
        } else {
            $query->where('status', $status);
        }

        if ($request->filled('q')) {
            $search = trim((string) $request->query('q'));
            $query->where(function ($q) use ($search) {
                $q->where('nama_lomba', 'like', "%{$search}%")
                    ->orWhereHas('mahasiswa', fn ($m) => $m->where('nama', 'like', "%{$search}%"))
                    ->orWhereHas('prodi', fn ($p) => $p->where('nama', 'like', "%{$search}%"));
            });
        }

        $pengajuan = $query->paginate((int) $request->query('per_page', 15));

        $menungguSkCount = Pengajuan::whereIn('status', ['diterima', 'terkonversi'])->where('sk_uploaded', false)->count();
        $skTerunggahCount = Pengajuan::where(function ($q) {
            $q->where('status', 'selesai')->orWhere('sk_uploaded', true);
        })->count();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'items' => collect($pengajuan->items())->map->toFrontendFormat()->values(),
                'counts' => [
                    'menunggu_sk' => $menungguSkCount,
                    'sk_terunggah' => $skTerunggahCount,
                    'total' => $menungguSkCount + $skTerunggahCount,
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

    public function show(int $id): JsonResponse
    {
        $pengajuan = Pengajuan::with([
            'mahasiswa:id,nama,nim_nip,email,no_whatsapp',
            'prodi:id,kode,singkatan,nama',
            'bidang:id,nama',
            'tingkatan:id,nama,urutan',
            'tahapan:id,kode,nama,urutan',
            'verifikator:id,nama',
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
            'histories',
        ])->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $pengajuan->toFrontendFormat(),
        ]);
    }

    public function uploadSk(UploadSkRequest $request, int $id, PengajuanService $pengajuanService): JsonResponse
    {
        $pengajuan = Pengajuan::findOrFail($id);
        $updated = $pengajuanService->uploadSk($pengajuan, $request->user(), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'SK final berhasil diunggah.',
            'data' => $updated->toFrontendFormat(),
        ]);
    }

    public function finalisasi(FinalisasiPengajuanRequest $request, int $id, PengajuanService $pengajuanService): JsonResponse
    {
        $pengajuan = Pengajuan::findOrFail($id);
        $updated = $pengajuanService->finalisasi($pengajuan, $request->user(), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan berhasil difinalisasi. Status berubah menjadi selesai.',
            'data' => $updated->toFrontendFormat(),
        ]);
    }
}
