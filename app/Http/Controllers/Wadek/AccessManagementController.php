<?php

namespace App\Http\Controllers\Wadek;

use App\Http\Controllers\Controller;
use App\Models\Prodi;
use App\Models\User;
use App\Models\VerifikatorProdi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccessManagementController extends Controller
{
    private const MANAGED_ROLES = ['verifikator', 'tendik', 'kaprodi'];

    public function index(Request $request): JsonResponse
    {
        $query = User::with(['prodi:id,singkatan,nama', 'verifikatorProdis.prodi:id,singkatan,nama'])
            ->where(function ($q) {
                $q->whereJsonContains('role', 'verifikator')
                    ->orWhereJsonContains('role', 'tendik')
                    ->orWhereJsonContains('role', 'kaprodi');
            })
            ->orderBy('id');

        if ($request->filled('q')) {
            $search = trim((string) $request->query('q'));
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhereHas('prodi', fn ($p) => $p->where('nama', 'like', "%{$search}%"));
            });
        }

        $users = $query->get()->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->nama,
            'nama' => $u->nama,
            'email' => $u->email,
            'nim_nip' => $u->nim_nip,
            'prodi' => $u->prodi?->nama ?? ($u->verifikatorProdis->firstWhere('is_active', 1)?->prodi?->nama ?? 'Lintas Prodi'),
            'prodi_id' => $u->prodi_id,
            'roles' => $u->getDisplayRoles(),
            'role_codes' => $u->getRoleList(),
        ])->values();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'items' => $users,
                'managed_roles' => ['Verifikator', 'Tendik', 'Kaprodi'],
            ],
        ]);
    }

    public function grantRole(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'string'],
            'prodi_id' => ['nullable', 'integer', 'exists:prodi,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $roleName = strtolower(trim($validated['role']));
        if (!in_array($roleName, self::MANAGED_ROLES, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Wadek hanya mengelola role Verifikator, Tendik, dan Kaprodi.',
            ], 422);
        }

        $user = User::findOrFail($id);
        if ($user->hasRole('wadek')) {
            return response()->json([
                'success' => false,
                'message' => 'Role Wadek tidak dikelola melalui halaman Manajemen Hak Akses.',
            ], 403);
        }

        $user->assignRole($roleName, $request->user()->id, $validated['notes'] ?? "Role {$roleName} diberikan oleh Wadek.");

        if ($roleName === 'verifikator') {
            $prodiId = $validated['prodi_id'] ?? $user->prodi_id ?? Prodi::orderBy('id')->value('id');
            if ($prodiId) {
                VerifikatorProdi::updateOrCreate(
                    ['user_id' => $user->id, 'prodi_id' => $prodiId],
                    ['assigned_by' => $request->user()->id, 'is_active' => 1]
                );
            }
        }

        $user->refresh()->load(['prodi', 'verifikatorProdis.prodi']);

        return response()->json([
            'success' => true,
            'message' => "Role '" . ucfirst($roleName) . "' berhasil ditambahkan ke user {$user->nama}.",
            'data' => [
                'id' => $user->id,
                'name' => $user->nama,
                'email' => $user->email,
                'roles' => $user->getDisplayRoles(),
                'role_codes' => $user->getRoleList(),
            ],
        ]);
    }

    public function revokeRole(Request $request, int $id, string $role): JsonResponse
    {
        $roleName = strtolower(trim($role));
        if (!in_array($roleName, self::MANAGED_ROLES, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Role Wadek tidak dapat dicabut melalui endpoint ini.',
            ], 403);
        }

        $user = User::findOrFail($id);
        if ($user->hasRole('wadek')) {
            return response()->json([
                'success' => false,
                'message' => 'Role Wadek tidak dikelola melalui halaman Manajemen Hak Akses.',
            ], 403);
        }

        try {
            $revoked = $user->revokeRole($roleName, $request->user()->id, "Role {$roleName} dicabut oleh Wadek.");
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        if (!$revoked) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak memiliki role tersebut.',
            ], 404);
        }

        if ($roleName === 'verifikator') {
            VerifikatorProdi::where('user_id', $user->id)->update(['is_active' => 0]);
        }

        $user->refresh()->load(['prodi', 'verifikatorProdis.prodi']);

        return response()->json([
            'success' => true,
            'message' => "Role '" . ucfirst($roleName) . "' berhasil dicabut dari user {$user->nama}.",
            'data' => [
                'id' => $user->id,
                'name' => $user->nama,
                'email' => $user->email,
                'roles' => $user->getDisplayRoles(),
                'role_codes' => $user->getRoleList(),
            ],
        ]);
    }
}
