<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::with(['prodi', 'roles', 'verifikatorProdis.prodi'])
            ->where('email', $request->email)
            ->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Email atau password salah.'],
            ]);
        }

        $token = $user->createToken('simpresma-token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'token' => $token,
                'user' => $this->formatUser($user),
                'redirect_path' => $this->rolePath($user->resolveActiveRole()),
            ],
        ]);
    }

    public function mockAccounts(): JsonResponse
    {
        if (app()->isProduction() && !config('app.debug')) {
            abort(403, 'Simulasi mock access tidak tersedia di lingkungan produksi.');
        }

        $users = User::with(['prodi', 'verifikatorProdis.prodi'])
            ->orderBy('id')
            ->get()
            ->map(fn (User $u) => $this->formatUser($u));

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $users,
        ]);
    }

    public function mockLogin(Request $request): JsonResponse
    {
        if (app()->isProduction() && !config('app.debug')) {
            abort(403, 'Simulasi mock login tidak tersedia di lingkungan produksi.');
        }

        $validated = $request->validate([
            'email' => 'required|email',
            'role' => 'nullable|string|max:30',
        ]);

        $user = User::with(['prodi', 'roles', 'verifikatorProdis.prodi'])
            ->where('email', $validated['email'])
            ->firstOrFail();

        if (!empty($validated['role'])) {
            $requestedRole = strtolower(trim($validated['role']));
            if (!$user->hasRole($requestedRole)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pengguna tidak memiliki role yang dipilih.',
                ], 403);
            }
            $user->update(['active_role' => $requestedRole]);
        } else {
            $user->update(['active_role' => $user->resolveActiveRole()]);
        }

        $token = $user->createToken('simpresma-mock-token')->plainTextToken;
        $activeRole = $user->resolveActiveRole();

        return response()->json([
            'success' => true,
            'message' => 'Login simulasi berhasil.',
            'data' => [
                'token' => $token,
                'user' => $this->formatUser($user->fresh(['prodi', 'roles', 'verifikatorProdis.prodi'])),
                'redirect_path' => $this->rolePath($activeRole),
            ],
        ]);
    }

    public function switchRole(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'role' => 'required|string|max:30',
        ]);

        $user = $request->user();
        if ($user->hasRole('wadek')) {
            return response()->json([
                'success' => false,
                'message' => 'Wadek tidak menggunakan Switch Role sesuai aturan sistem.',
            ], 403);
        }

        $targetRole = strtolower(trim($validated['role']));
        if (!$user->hasRole($targetRole)) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk role tersebut.',
            ], 403);
        }

        $user->update(['active_role' => $targetRole]);

        return response()->json([
            'success' => true,
            'message' => 'Role aktif berhasil diubah.',
            'data' => [
                'user' => $this->formatUser($user->fresh(['prodi', 'roles', 'verifikatorProdis.prodi'])),
                'active_role' => $targetRole,
                'redirect_path' => $this->rolePath($targetRole),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['prodi', 'roles', 'verifikatorProdis.prodi']);

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $this->formatUser($user),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama' => ['sometimes', 'string', 'min:2', 'max:150'],
            'no_whatsapp' => ['nullable', 'string', 'max:20'],
        ]);

        $user = $request->user();
        $updates = [];

        if (isset($validated['nama'])) {
            $updates['nama'] = strip_tags(trim($validated['nama']));
        }
        if (array_key_exists('no_whatsapp', $validated)) {
            $updates['no_whatsapp'] = $validated['no_whatsapp'] !== null ? strip_tags(trim($validated['no_whatsapp'])) : null;
        }

        if (!empty($updates)) {
            $user->update($updates);
        }

        return response()->json([
            'success' => true,
            'message' => 'Profil berhasil diperbarui.',
            'data' => $this->formatUser($user->fresh(['prodi', 'roles', 'verifikatorProdis.prodi'])),
        ]);
    }

    public function connectTelegram(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_chat_id' => ['required', 'string', 'regex:/^\d+$/'],
        ], [
            'telegram_chat_id.required' => 'Chat ID Telegram wajib diisi.',
            'telegram_chat_id.regex' => 'Chat ID Telegram harus berupa angka.',
        ]);

        $user = $request->user();

        $existing = User::where('telegram_chat_id', $validated['telegram_chat_id'])
            ->where('id', '!=', $user->id)
            ->exists();

        if ($existing) {
            throw ValidationException::withMessages([
                'telegram_chat_id' => ['Chat ID ini sudah terhubung dengan akun lain.'],
            ]);
        }

        $user->update([
            'telegram_chat_id' => $validated['telegram_chat_id'],
            'telegram_connected_at' => now(),
        ]);

        try {
            app(TelegramService::class)->sendMessage(
                $validated['telegram_chat_id'],
                implode("\n", [
                    "<b>Akun Berhasil Terhubung</b>",
                    "",
                    "Halo <b>{$user->nama}</b>,",
                    "Akun SIMPRESMA Anda kini terhubung dengan Telegram.",
                    "",
                    "— SIMPRESMA @" . config('services.telegram.bot_username'),
                ])
            );
        } catch (\Throwable) {
            // Do not fail profile linking if Telegram bot API is unavailable
        }

        return response()->json([
            'success' => true,
            'message' => 'Akun Telegram berhasil dihubungkan.',
            'data' => $this->formatUser($user->fresh(['prodi', 'roles', 'verifikatorProdis.prodi'])),
        ]);
    }

    public function disconnectTelegram(Request $request): JsonResponse
    {
        $user = $request->user();

        $user->update([
            'telegram_chat_id' => null,
            'telegram_connected_at' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Koneksi Telegram berhasil diputus.',
            'data' => $this->formatUser($user->fresh(['prodi', 'roles', 'verifikatorProdis.prodi'])),
        ]);
    }

    private function formatUser(User $user): array
    {
        $activeRole = $user->resolveActiveRole();
        $scopeProdi = $user->prodi?->nama;

        if (!$scopeProdi && $user->relationLoaded('verifikatorProdis')) {
            $firstActiveScope = $user->verifikatorProdis->firstWhere('is_active', 1);
            $scopeProdi = $firstActiveScope?->prodi?->nama;
        }

        return [
            'id' => $user->id,
            'nim_nip' => $user->nim_nip,
            'nama' => $user->nama,
            'name' => $user->nama,
            'email' => $user->email,
            'no_whatsapp' => $user->no_whatsapp,
            'telegram_connected' => !empty($user->telegram_chat_id),
            'telegram_connected_at' => $user->telegram_connected_at?->toISOString(),
            'prodi' => $user->prodi ? [
                'id' => $user->prodi->id,
                'singkatan' => $user->prodi->singkatan,
                'nama' => $user->prodi->nama,
            ] : null,
            'prodi_name' => $scopeProdi,
            'roles' => $user->getRoleList(),
            'display_roles' => $user->getDisplayRoles(),
            'active_role' => $activeRole,
            'active_display_role' => ucfirst($activeRole),
            'can_switch_role' => !$user->hasRole('wadek') && count($user->getRoleList()) > 1,
        ];
    }

    private function rolePath(string $role): string
    {
        return match (strtolower($role)) {
            'mahasiswa' => '/mahasiswa/dashboard',
            'verifikator' => '/verifikator/dashboard',
            'tendik' => '/tendik/data-prestasi',
            'wadek' => '/wadek/dashboard',
            'kaprodi' => '/kaprodi/dashboard',
            default => '/mahasiswa/dashboard',
        };
    }
}
