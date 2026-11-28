<?php

namespace App\Http\Controllers\Wadek;

use App\Http\Controllers\Controller;
use App\Http\Requests\Wadek\AssignVerifikatorRequest;
use App\Models\User;
use App\Models\VerifikatorProdi;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class VerifikatorController extends Controller
{
    public function index(): JsonResponse
    {
        $verifikators = VerifikatorProdi::with([
            'user:id,nim_nip,nama,email,no_whatsapp',
            'prodi:id,kode,singkatan,nama',
            'assignedBy:id,nama',
        ])
            ->where('is_active', 1)
            ->orderBy('prodi_id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $verifikators,
        ]);
    }

    public function store(AssignVerifikatorRequest $request): JsonResponse
    {
        $data = $request->validated();

        return DB::transaction(function () use ($data, $request) {
            $verifikatorProdi = VerifikatorProdi::updateOrCreate(
                [
                    'user_id' => $data['user_id'],
                    'prodi_id' => $data['prodi_id'],
                ],
                [
                    'assigned_by' => $request->user()->id,
                    'is_active' => 1,
                ]
            );

            $user = User::findOrFail($data['user_id']);
            $user->assignRole('verifikator', $request->user()->id, 'Ditugaskan sebagai Verifikator Prodi oleh Wadek.');

            return response()->json([
                'success' => true,
                'message' => 'Verifikator berhasil di-assign ke program studi.',
                'data' => $verifikatorProdi->load(['user:id,nim_nip,nama,email', 'prodi:id,kode,singkatan,nama']),
            ], 201);
        });
    }

    public function destroy(int $id): JsonResponse
    {
        $verifikatorProdi = VerifikatorProdi::findOrFail($id);

        return DB::transaction(function () use ($verifikatorProdi) {
            $userId = $verifikatorProdi->user_id;
            $verifikatorProdi->update(['is_active' => 0]);

            $sisaProdiAktif = VerifikatorProdi::where('user_id', $userId)
                ->where('is_active', 1)
                ->count();

            if ($sisaProdiAktif === 0) {
                $user = User::find($userId);
                if ($user && count($user->getRoleList()) > 1) {
                    $user->revokeRole('verifikator', null, 'Semua scope prodi verifikator dicabut.');
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Verifikator berhasil dicabut dari program studi.',
                'data' => null,
            ]);
        });
    }
}
