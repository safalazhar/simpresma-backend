<?php

namespace App\Http\Controllers\Kaprodi;

use App\Exports\PengajuanExport;
use App\Http\Controllers\Controller;
use App\Models\BidangLomba;
use App\Models\MatriksKonversi;
use App\Models\Pengajuan;
use App\Models\Prodi;
use App\Models\TingkatanLomba;
use App\Models\VerifikatorProdi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KaprodiController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $prodiId = $this->resolveScopeProdiId($request);
        $prodi = Prodi::findOrFail($prodiId);

        $rows = Pengajuan::with([
            'mahasiswa:id,nama,nim_nip',
            'prodi:id,kode,singkatan,nama',
            'bidang:id,nama',
            'tingkatan:id,nama,urutan',
            'tahapan:id,kode,nama,urutan',
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
            'histories',
        ])->where('prodi_id', $prodiId)->latest('id')->get();

        $allProdis = Prodi::orderBy('id')->get();
        $grandTotal = max(1, Pengajuan::count());
        $facultySummary = $allProdis->map(function (Prodi $p) use ($grandTotal) {
            $count = Pengajuan::where('prodi_id', $p->id)->count();

            return [
                'prodi' => $p->nama,
                'singkatan' => $p->singkatan,
                'persentase' => Pengajuan::count() > 0 ? round(($count / $grandTotal) * 100, 1) : 0.0,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'prodi' => $prodi->only(['id', 'kode', 'singkatan', 'nama']),
                'stats' => [
                    'total_pengajuan' => $rows->count(),
                    'menunggu_verifikasi' => $rows->where('status', 'pending')->count(),
                    'disetujui' => $rows->where('status', 'diterima')->count(),
                    'selesai_konversi' => $rows->whereIn('status', ['terkonversi', 'selesai'])->count(),
                    'ditolak' => $rows->where('status', 'ditolak')->count(),
                ],
                'capaian_prodi' => $facultySummary,
                'recent' => $rows->take(5)->map->toFrontendFormat()->values(),
            ],
        ]);
    }

    public function monitoring(Request $request): JsonResponse
    {
        $prodiId = $this->resolveScopeProdiId($request);

        $query = Pengajuan::with([
            'mahasiswa:id,nama,nim_nip,no_whatsapp',
            'prodi:id,kode,singkatan,nama',
            'bidang:id,nama',
            'tingkatan:id,nama,urutan',
            'tahapan:id,kode,nama,urutan',
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
            'histories',
        ])->where('prodi_id', $prodiId)->latest('id');

        if ($request->filled('q')) {
            $search = trim((string) $request->query('q'));
            $query->where(function ($q) use ($search) {
                $q->where('nama_lomba', 'like', "%{$search}%")
                    ->orWhere('status', 'like', "%{$search}%")
                    ->orWhereHas('mahasiswa', fn ($m) => $m->where('nama', 'like', "%{$search}%"));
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

    public function show(Request $request, int $id): JsonResponse
    {
        $prodiId = $this->resolveScopeProdiId($request);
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

        if ((int) $pengajuan->prodi_id !== $prodiId) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Kaprodi hanya dapat melihat pengajuan Program Studinya sendiri.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $pengajuan->toFrontendFormat(),
        ]);
    }

    public function rekap(Request $request): JsonResponse
    {
        $prodiId = $this->resolveScopeProdiId($request);
        $rows = Pengajuan::where('prodi_id', $prodiId)->get();

        $bidangs = BidangLomba::where('is_active', 1)->orderBy('id')->get();
        $rekapBidang = $bidangs->map(fn (BidangLomba $b) => [
            'bidang_id' => $b->id,
            'bidang' => $b->nama,
            'total' => $rows->where('bidang_id', $b->id)->count(),
        ])->values();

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
                'prodi_id' => $prodiId,
                'total' => $rows->count(),
                'per_bidang' => $rekapBidang,
                'per_tingkatan' => $rekapTingkatan,
            ],
        ]);
    }

    public function konversi(Request $request): JsonResponse
    {
        $prodiId = $this->resolveScopeProdiId($request);
        $paginated = Pengajuan::with([
            'mahasiswa:id,nama,nim_nip',
            'prodi:id,kode,singkatan,nama',
            'bidang:id,nama',
            'tingkatan:id,nama,urutan',
            'tahapan:id,kode,nama,urutan',
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
            'histories',
        ])
            ->where('prodi_id', $prodiId)
            ->whereIn('status', ['terkonversi', 'selesai'])
            ->latest('id')
            ->paginate((int) $request->query('per_page', 15));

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

    public function performaVerifikator(Request $request): JsonResponse
    {
        $prodiId = $this->resolveScopeProdiId($request);
        $prodi = Prodi::findOrFail($prodiId);

        $verifiers = VerifikatorProdi::with(['user:id,nama,email'])
            ->where('prodi_id', $prodiId)
            ->where('is_active', 1)
            ->get();

        $processedCount = Pengajuan::where('prodi_id', $prodiId)->where('status', '!=', 'pending')->count();
        $backlogCount = Pengajuan::where('prodi_id', $prodiId)->where('status', 'pending')->count();
        $avgHours = Pengajuan::where('prodi_id', $prodiId)
            ->where('status', '!=', 'pending')
            ->whereNotNull('verified_at')
            ->get(['created_at', 'verified_at'])
            ->avg(fn ($row) => max(0, $row->created_at->diffInHours($row->verified_at)));

        $avgDays = $avgHours !== null ? round($avgHours / 24, 1) : 0.0;

        $items = $verifiers->map(fn (VerifikatorProdi $vp) => [
            'verifikator_id' => $vp->user_id,
            'verifikator' => $vp->user?->nama ?? "Dosen Verifikator {$prodi->singkatan}",
            'program_studi' => $prodi->nama,
            'sudah_diproses' => $processedCount,
            'backlog' => $backlogCount,
            'rata_rata_respons_hari' => $avgDays,
            'rata_rata_respons' => number_format($avgDays, 1, ',', '') . ' hari',
        ])->values();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $items,
        ]);
    }

    public function matriks(): JsonResponse
    {
        $matriks = MatriksKonversi::with(['tingkatan:id,nama,urutan', 'tahapan:id,kode,nama,urutan'])
            ->orderBy('tingkatan_id')
            ->orderBy('tahapan_id')
            ->get()
            ->map(fn (MatriksKonversi $row) => $row->toFrontendFormat());

        return response()->json([
            'success' => true,
            'message' => 'OK (Read-only)',
            'data' => $matriks,
        ]);
    }

    public function export(Request $request): BinaryFileResponse|StreamedResponse|Response
    {
        $prodiId = $this->resolveScopeProdiId($request);
        $request->validate([
            'format' => ['sometimes', 'string', 'in:xlsx,csv'],
        ]);

        $data = Pengajuan::with([
            'mahasiswa:id,nama,nim_nip',
            'prodi:id,kode,singkatan,nama',
            'bidang:id,nama',
            'tingkatan:id,nama',
            'tahapan:id,nama',
            'verifikator:id,nama',
            'pengajuanMataKuliahs.mataKuliah:id,kode_mk,nama_mk,sks',
        ])->where('prodi_id', $prodiId)->orderBy('created_at', 'desc')->get();

        $prodi = Prodi::findOrFail($prodiId);
        $format = $request->input('format', 'xlsx');
        $slug = str_replace(' ', '_', $prodi->nama);
        $filename = "Laporan_SIMPRESMA_{$slug}." . $format;
        $writerType = $format === 'csv' ? \Maatwebsite\Excel\Excel::CSV : \Maatwebsite\Excel\Excel::XLSX;

        return Excel::download(new PengajuanExport($data), $filename, $writerType, [
            'Access-Control-Expose-Headers' => 'Content-Disposition',
        ]);
    }

    private function resolveScopeProdiId(Request $request): int
    {
        $user = $request->user();
        if (!$user->prodi_id) {
            abort(403, 'Akun Kaprodi belum terhubung ke Program Studi manapun.');
        }

        if ($request->filled('prodi_id') && (int) $request->query('prodi_id') !== (int) $user->prodi_id) {
            abort(403, 'Akses ditolak. Kaprodi hanya boleh mengakses data Program Studinya sendiri.');
        }

        if ($request->filled('prodi')) {
            $requested = strtolower(trim((string) $request->query('prodi')));
            $ownProdi = Prodi::find($user->prodi_id);
            if ($ownProdi && strtolower($ownProdi->singkatan) !== $requested && strtolower($ownProdi->nama) !== $requested) {
                abort(403, 'Akses ditolak. Kaprodi hanya boleh mengakses data Program Studinya sendiri.');
            }
        }

        return (int) $user->prodi_id;
    }
}
