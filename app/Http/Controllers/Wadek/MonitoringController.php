<?php

namespace App\Http\Controllers\Wadek;

use App\Http\Controllers\Controller;
use App\Models\BidangLomba;
use App\Models\Pengajuan;
use App\Models\Prodi;
use App\Models\TingkatanLomba;
use App\Models\User;
use App\Models\VerifikatorProdi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MonitoringController extends Controller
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
        ])->latest('id')->get();

        $totalMahasiswa = User::where(function ($q) {
            $q->whereJsonContains('role', 'mahasiswa')
                ->orWhereHas('roles', fn ($r) => $r->where('name', 'mahasiswa'));
        })->count();

        $verifiedCount = $all->filter(fn (Pengajuan $p) => in_array($p->status, ['diterima', 'terkonversi', 'selesai', 'ditolak'], true))->count();

        $prodis = Prodi::orderBy('id')->get();
        $grandTotal = max(1, $all->count());
        $perProdi = $prodis->map(function (Prodi $prodi) use ($all, $grandTotal) {
            $count = $all->where('prodi_id', $prodi->id)->count();

            return [
                'prodi_id' => $prodi->id,
                'singkatan' => $prodi->singkatan,
                'nama' => $prodi->nama,
                'total' => $count,
                'persentase' => $all->count() > 0 ? round(($count / $grandTotal) * 100, 1) : 0.0,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'stats' => [
                    'total_mahasiswa' => $totalMahasiswa,
                    'total_prestasi' => $all->count(),
                    'terverifikasi' => $verifiedCount,
                    'program_studi' => $prodis->count(),
                ],
                'status_distribution' => [
                    'pending' => $all->where('status', 'pending')->count(),
                    'diterima' => $all->where('status', 'diterima')->count(),
                    'terkonversi' => $all->whereIn('status', ['terkonversi', 'selesai'])->count(),
                    'ditolak' => $all->where('status', 'ditolak')->count(),
                ],
                'prodi_distribution' => $perProdi,
                'recent' => $all->take(5)->map->toFrontendFormat()->values(),
            ],
        ]);
    }

    public function monitoring(Request $request): JsonResponse
    {
        $query = Pengajuan::with([
            'mahasiswa:id,nama,nim_nip,no_whatsapp',
            'prodi:id,kode,singkatan,nama',
            'bidang:id,nama',
            'tingkatan:id,nama,urutan',
            'tahapan:id,kode,nama,urutan',
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
            'verifikator:id,nama',
            'histories',
        ])->latest('id');

        $this->applyProdiFilter($query, $request);

        if ($request->filled('status')) {
            $query->where('status', strtolower((string) $request->query('status')));
        }

        if ($request->filled('q')) {
            $search = trim((string) $request->query('q'));
            $query->where(function ($q) use ($search) {
                $q->where('nama_lomba', 'like', "%{$search}%")
                    ->orWhereHas('mahasiswa', fn ($m) => $m->where('nama', 'like', "%{$search}%"))
                    ->orWhereHas('prodi', fn ($p) => $p->where('nama', 'like', "%{$search}%"));
            });
        }

        $paginated = $query->paginate((int) $request->query('per_page', 15));

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'items' => collect($paginated->items())->map->toFrontendFormat()->values(),
                'meta' => [
                    'current_page' => $paginated->currentPage(),
                    'last_page' => $paginated->lastPage(),
                    'per_page' => $paginated->perPage(),
                    'total' => $paginated->total(),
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
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
            'verifikator:id,nama',
            'tendik:id,nama',
            'histories',
        ])->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $pengajuan->toFrontendFormat(),
        ]);
    }

    public function rekap(Request $request): JsonResponse
    {
        $query = Pengajuan::with(['bidang:id,nama', 'tingkatan:id,nama', 'prodi:id,singkatan,nama']);
        $this->applyProdiFilter($query, $request);
        $rows = $query->get();

        $bidangs = BidangLomba::where('is_active', 1)->orderBy('id')->get();
        $rekapBidang = $bidangs->map(fn (BidangLomba $b) => [
            'bidang_id' => $b->id,
            'bidang' => $b->nama,
            'total' => $rows->where('bidang_id', $b->id)->count(),
        ])->values();

        $unassignedBidang = $rows->whereNull('bidang_id')->count();
        if ($unassignedBidang > 0) {
            $rekapBidang->push(['bidang_id' => null, 'bidang' => '-', 'total' => $unassignedBidang]);
        }

        $tingkatans = TingkatanLomba::orderBy('urutan')->get();
        $rekapTingkatan = $tingkatans->map(fn (TingkatanLomba $t) => [
            'tingkatan_id' => $t->id,
            'tingkatan' => $t->nama,
            'total' => $rows->where('tingkatan_id', $t->id)->count(),
        ])->values();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'total' => $rows->count(),
                'per_bidang' => $rekapBidang,
                'per_tingkatan' => $rekapTingkatan,
            ],
        ]);
    }

    public function konversi(Request $request): JsonResponse
    {
        $query = Pengajuan::with([
            'mahasiswa:id,nama,nim_nip',
            'prodi:id,kode,singkatan,nama',
            'bidang:id,nama',
            'tingkatan:id,nama,urutan',
            'tahapan:id,kode,nama,urutan',
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
            'histories',
        ])->whereIn('status', ['terkonversi', 'selesai'])->latest('id');

        $this->applyProdiFilter($query, $request);
        $paginated = $query->paginate((int) $request->query('per_page', 15));

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'items' => collect($paginated->items())->map->toFrontendFormat()->values(),
                'meta' => [
                    'current_page' => $paginated->currentPage(),
                    'last_page' => $paginated->lastPage(),
                    'per_page' => $paginated->perPage(),
                    'total' => $paginated->total(),
                ],
            ],
        ]);
    }

    public function performaVerifikator(): JsonResponse
    {
        $verifiers = VerifikatorProdi::with(['user:id,nama,email', 'prodi:id,singkatan,nama'])
            ->where('is_active', 1)
            ->orderBy('prodi_id')
            ->get();

        $data = $verifiers->map(function (VerifikatorProdi $vp) {
            $processedQuery = Pengajuan::where('prodi_id', $vp->prodi_id)
                ->where('status', '!=', 'pending');

            $processedCount = (clone $processedQuery)->count();
            $backlogCount = Pengajuan::where('prodi_id', $vp->prodi_id)
                ->where('status', 'pending')
                ->count();

            $avgHours = (clone $processedQuery)
                ->whereNotNull('verified_at')
                ->get(['created_at', 'verified_at'])
                ->avg(fn ($row) => max(0, $row->created_at->diffInHours($row->verified_at)));

            $avgDays = $avgHours !== null ? round($avgHours / 24, 1) : 0.0;

            return [
                'verifikator_id' => $vp->user_id,
                'verifikator' => $vp->user?->nama ?? '-',
                'email' => $vp->user?->email ?? '-',
                'prodi_id' => $vp->prodi_id,
                'prodi' => $vp->prodi?->nama ?? '-',
                'sudah_diproses' => $processedCount,
                'backlog' => $backlogCount,
                'rata_rata_respons_hari' => $avgDays,
                'rata_rata_respons' => number_format($avgDays, 1, ',', '') . ' hari',
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $data,
        ]);
    }

    private function applyProdiFilter($query, Request $request): void
    {
        if ($request->filled('prodi_id')) {
            $query->where('prodi_id', (int) $request->query('prodi_id'));
        } elseif ($request->filled('prodi')) {
            $prodiParam = trim((string) $request->query('prodi'));
            $query->whereHas('prodi', function ($q) use ($prodiParam) {
                $q->where('singkatan', strtoupper($prodiParam))
                    ->orWhere('nama', $prodiParam);
            });
        }
    }
}
