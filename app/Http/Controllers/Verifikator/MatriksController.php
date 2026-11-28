<?php

namespace App\Http\Controllers\Verifikator;

use App\Http\Controllers\Controller;
use App\Http\Requests\Verifikator\UpdateMatriksRequest;
use App\Models\MatriksKonversi;
use App\Models\TahapanLomba;
use App\Models\TingkatanLomba;
use App\Services\MatriksService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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
            'message' => 'OK',
            'data' => $matriks,
        ]);
    }

    public function store(UpdateMatriksRequest $request, MatriksService $matriksService): JsonResponse
    {
        $data = $request->validated();

        $tingkatanId = $data['tingkatan_id'] ?? TingkatanLomba::where('nama', $data['tingkatan'] ?? '')->value('id');
        $tahapanId = $data['tahapan_id'] ?? TahapanLomba::where('nama', $data['tahapan'] ?? '')->value('id');

        if (!$tingkatanId || !$tahapanId) {
            throw ValidationException::withMessages([
                'tingkatan_id' => ['Kombinasi tingkatan dan tahapan wajib valid.'],
            ]);
        }

        $parsedSks = isset($data['sks']) ? $matriksService->parseSksRange($data['sks']) : [
            'min_sks' => $data['min_sks'] ?? null,
            'max_sks' => $data['max_sks'] ?? null,
            'rentang_sks' => isset($data['min_sks']) ? ($data['min_sks'] === ($data['max_sks'] ?? $data['min_sks']) ? (string) $data['min_sks'] : "{$data['min_sks']}–{$data['max_sks']}") : '-',
        ];

        $existing = MatriksKonversi::where('tingkatan_id', $tingkatanId)->where('tahapan_id', $tahapanId)->first();
        $nilai = $data['huruf_nilai'] ?? $data['nilai'] ?? ($existing?->huruf_nilai ?? '-');

        $payload = [
            'updated_by' => $request->user()->id,
            'is_active' => 1,
        ];

        if (array_key_exists('sks', $data) || array_key_exists('min_sks', $data) || !$existing) {
            $payload['min_sks'] = $parsedSks['min_sks'];
            $payload['max_sks'] = $parsedSks['max_sks'];
            $payload['rentang_sks'] = $parsedSks['rentang_sks'];
        }
        if (array_key_exists('nilai', $data) || array_key_exists('huruf_nilai', $data) || !$existing) {
            $payload['huruf_nilai'] = $nilai;
        }

        $matriks = MatriksKonversi::updateOrCreate(
            ['tingkatan_id' => $tingkatanId, 'tahapan_id' => $tahapanId],
            $payload
        );

        return response()->json([
            'success' => true,
            'message' => 'Data matriks berhasil disimpan.',
            'data' => $matriks->fresh(['tingkatan', 'tahapan', 'updatedBy'])->toFrontendFormat(),
        ], $existing ? 200 : 201);
    }

    public function update(UpdateMatriksRequest $request, int $id, MatriksService $matriksService): JsonResponse
    {
        $matriks = MatriksKonversi::findOrFail($id);
        $data = $request->validated();

        $updates = ['updated_by' => $request->user()->id];

        if (array_key_exists('sks', $data)) {
            $parsed = $matriksService->parseSksRange($data['sks']);
            $updates['min_sks'] = $parsed['min_sks'];
            $updates['max_sks'] = $parsed['max_sks'];
            $updates['rentang_sks'] = $parsed['rentang_sks'];
        } elseif (array_key_exists('min_sks', $data) || array_key_exists('max_sks', $data)) {
            $min = $data['min_sks'] ?? null;
            $max = $data['max_sks'] ?? $min;
            $updates['min_sks'] = $min;
            $updates['max_sks'] = $max;
            $updates['rentang_sks'] = $min === null ? '-' : ($min === $max ? (string) $min : "{$min}–{$max}");
        }

        if (array_key_exists('huruf_nilai', $data) || array_key_exists('nilai', $data)) {
            $updates['huruf_nilai'] = $data['huruf_nilai'] ?? $data['nilai'] ?? '-';
        }

        $matriks->update($updates);

        return response()->json([
            'success' => true,
            'message' => 'Matriks konversi berhasil diperbarui.',
            'data' => $matriks->fresh(['tingkatan', 'tahapan', 'updatedBy'])->toFrontendFormat(),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $matriks = MatriksKonversi::findOrFail($id);
        $field = $request->query('field', 'all');

        $updates = ['updated_by' => $request->user()->id];
        if ($field === 'sks') {
            $updates['min_sks'] = null;
            $updates['max_sks'] = null;
            $updates['rentang_sks'] = '-';
        } elseif ($field === 'nilai') {
            $updates['huruf_nilai'] = '-';
        } else {
            $updates['min_sks'] = null;
            $updates['max_sks'] = null;
            $updates['rentang_sks'] = '-';
            $updates['huruf_nilai'] = '-';
        }

        $matriks->update($updates);

        return response()->json([
            'success' => true,
            'message' => 'Data matriks berhasil dihapus/direset.',
            'data' => $matriks->fresh(['tingkatan', 'tahapan', 'updatedBy'])->toFrontendFormat(),
        ]);
    }
}
