<?php

namespace App\Http\Controllers\Wadek;

use App\Http\Controllers\Controller;
use App\Models\BidangLomba;
use App\Models\BidangMataKuliah;
use App\Models\MataKuliah;
use App\Models\Prodi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BidangMataKuliahController extends Controller
{
    public function listBidang(): JsonResponse
    {
        $bidangs = BidangLomba::where('is_active', 1)
            ->with(['mataKuliahs' => function ($q) {
                $q->wherePivot('is_active', 1)
                    ->where('mata_kuliah.is_active', 1)
                    ->with('prodi:id,singkatan,nama');
            }])
            ->orderBy('id')
            ->get()
            ->map(fn (BidangLomba $b) => [
                'id' => $b->id,
                'nama' => $b->nama,
                'keterangan' => $b->keterangan,
                'jumlah_mata_kuliah' => $b->mataKuliahs->count(),
                'mata_kuliah' => $b->mataKuliahs->map(fn (MataKuliah $mk) => [
                    'id' => $mk->id,
                    'mapping_id' => $mk->pivot->id ?? null,
                    'kode_mk' => $mk->kode_mk,
                    'nama_mk' => $mk->nama_mk,
                    'sks' => $mk->sks,
                    'prodi_id' => $mk->prodi_id,
                    'prodi' => $mk->prodi?->nama,
                ])->values(),
            ]);

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $bidangs,
        ]);
    }

    public function storeBidang(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ]);

        $nama = strip_tags(trim($validated['nama']));
        if ($nama === '') {
            throw ValidationException::withMessages(['nama' => ['Nama bidang wajib diisi.']]);
        }

        if (BidangLomba::whereRaw('LOWER(nama) = ?', [strtolower($nama)])->where('is_active', 1)->exists()) {
            throw ValidationException::withMessages(['nama' => ['Nama bidang tersebut sudah ada.']]);
        }

        $bidang = BidangLomba::create([
            'nama' => $nama,
            'keterangan' => isset($validated['keterangan']) ? strip_tags(trim($validated['keterangan'])) : null,
            'is_active' => 1,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Bidang berhasil ditambahkan.',
            'data' => $bidang,
        ], 201);
    }

    public function updateBidang(Request $request, int $id): JsonResponse
    {
        $bidang = BidangLomba::findOrFail($id);
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ]);

        $nama = strip_tags(trim($validated['nama']));
        $duplicate = BidangLomba::whereRaw('LOWER(nama) = ?', [strtolower($nama)])
            ->where('id', '!=', $bidang->id)
            ->where('is_active', 1)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['nama' => ['Nama bidang tersebut sudah ada.']]);
        }

        $bidang->update([
            'nama' => $nama,
            'keterangan' => array_key_exists('keterangan', $validated) ? strip_tags(trim((string) $validated['keterangan'])) : $bidang->keterangan,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Bidang berhasil diperbarui.',
            'data' => $bidang->fresh(),
        ]);
    }

    public function destroyBidang(int $id): JsonResponse
    {
        $bidang = BidangLomba::findOrFail($id);
        if (BidangLomba::where('is_active', 1)->count() <= 1) {
            return response()->json([
                'success' => false,
                'message' => 'Minimal harus ada satu bidang.',
            ], 422);
        }

        $bidang->update(['is_active' => 0]);

        return response()->json([
            'success' => true,
            'message' => 'Bidang berhasil dihapus.',
            'data' => null,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = BidangMataKuliah::with([
            'bidang:id,nama',
            'mataKuliah:id,kode_mk,nama_mk,sks,prodi_id',
            'mataKuliah.prodi:id,kode,singkatan,nama',
        ]);

        if ($request->filled('bidang_id')) {
            $query->where('bidang_id', (int) $request->input('bidang_id'));
        }

        if ($request->filled('prodi_id')) {
            $query->whereHas('mataKuliah', fn ($q) => $q->where('prodi_id', (int) $request->input('prodi_id')));
        }

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $query->orderBy('bidang_id')->orderBy('mata_kuliah_id')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bidang_id' => ['required', 'integer', 'exists:bidang_lomba,id'],
            'mata_kuliah_id' => ['required_without:nama_mk', 'integer', 'exists:mata_kuliah,id'],
            'prodi_id' => ['required_without:mata_kuliah_id', 'integer', 'exists:prodi,id'],
            'kode_mk' => ['nullable', 'string', 'max:20'],
            'nama_mk' => ['required_without:mata_kuliah_id', 'string', 'max:200'],
            'sks' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        if (!empty($validated['mata_kuliah_id'])) {
            $mkId = (int) $validated['mata_kuliah_id'];
        } else {
            $prodi = Prodi::findOrFail((int) $validated['prodi_id']);
            $namaMk = strip_tags(trim($validated['nama_mk']));
            $kodeMk = !empty($validated['kode_mk'])
                ? strtoupper(strip_tags(trim($validated['kode_mk'])))
                : strtoupper($prodi->singkatan) . rand(1000, 9999);

            $mk = MataKuliah::firstOrCreate(
                ['prodi_id' => $prodi->id, 'nama_mk' => $namaMk],
                ['kode_mk' => $kodeMk, 'sks' => (int) ($validated['sks'] ?? 3), 'is_active' => 1]
            );
            $mkId = $mk->id;
        }

        $exists = BidangMataKuliah::where('bidang_id', $validated['bidang_id'])
            ->where('mata_kuliah_id', $mkId)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'mata_kuliah_id' => ['Mapping bidang -> mata kuliah ini sudah ada.'],
            ]);
        }

        $mapping = BidangMataKuliah::create([
            'bidang_id' => $validated['bidang_id'],
            'mata_kuliah_id' => $mkId,
            'is_active' => 1,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pemetaan Mata Kuliah berhasil ditambahkan.',
            'data' => $mapping->load(['bidang:id,nama', 'mataKuliah:id,kode_mk,nama_mk,sks,prodi_id', 'mataKuliah.prodi:id,singkatan,nama']),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $mapping = BidangMataKuliah::findOrFail($id);
        $validated = $request->validate([
            'mata_kuliah_id' => ['sometimes', 'integer', 'exists:mata_kuliah,id'],
            'nama_mk' => ['sometimes', 'string', 'max:200'],
            'kode_mk' => ['sometimes', 'string', 'max:20'],
            'sks' => ['sometimes', 'integer', 'min:1', 'max:12'],
        ]);

        if (isset($validated['mata_kuliah_id'])) {
            $mapping->update(['mata_kuliah_id' => (int) $validated['mata_kuliah_id']]);
        } elseif (isset($validated['nama_mk']) || isset($validated['kode_mk']) || isset($validated['sks'])) {
            $mk = $mapping->mataKuliah;
            $mk->update(array_filter([
                'nama_mk' => isset($validated['nama_mk']) ? strip_tags(trim($validated['nama_mk'])) : null,
                'kode_mk' => isset($validated['kode_mk']) ? strtoupper(strip_tags(trim($validated['kode_mk']))) : null,
                'sks' => $validated['sks'] ?? null,
            ], fn ($v) => $v !== null));
        }

        return response()->json([
            'success' => true,
            'message' => 'Pemetaan Mata Kuliah berhasil diperbarui.',
            'data' => $mapping->fresh(['bidang:id,nama', 'mataKuliah:id,kode_mk,nama_mk,sks,prodi_id']),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $mapping = BidangMataKuliah::findOrFail($id);
        $mapping->delete();

        return response()->json([
            'success' => true,
            'message' => 'Pemetaan Mata Kuliah berhasil dihapus.',
            'data' => null,
        ]);
    }
}
