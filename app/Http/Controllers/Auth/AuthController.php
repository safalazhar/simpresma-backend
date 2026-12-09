<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:150'],
        ]);

        $status = Password::sendResetLink($validated);

        if ($status === Password::RESET_THROTTLED) {
            return response()->json([
                'success' => false,
                'message' => 'Tautan reset baru saja dikirim. Silakan tunggu sebelum meminta kembali.',
            ], 429);
        }

        if (!in_array($status, [Password::RESET_LINK_SENT, Password::INVALID_USER], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Tautan reset password tidak dapat dikirim saat ini.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Jika email terdaftar, tautan untuk mengatur ulang password akan dikirim.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:150'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset($validated, function (User $user, string $password): void {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();

            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'success' => false,
                'message' => 'Tautan reset password tidak valid atau sudah kedaluwarsa.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil diubah. Silakan masuk dengan password baru.',
        ]);
    }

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

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'min:2', 'max:150'],
            'nim_nip' => ['required', 'string', 'min:5', 'max:30', 'unique:users,nim_nip'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'prodi_id' => ['required', 'integer', 'exists:prodi,id'],
            'no_whatsapp' => ['nullable', 'string', 'max:20'],
            'telegram_chat_id' => ['nullable', 'string', 'regex:/^\d+$/', 'unique:users,telegram_chat_id'],
        ], [
            'nama.required' => 'Nama lengkap wajib diisi.',
            'nim_nip.required' => 'NIM wajib diisi.',
            'nim_nip.unique' => 'NIM sudah terdaftar di sistem.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar di sistem.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
            'prodi_id.required' => 'Program studi wajib dipilih.',
            'prodi_id.exists' => 'Program studi tidak valid.',
            'telegram_chat_id.regex' => 'Chat ID Telegram harus berupa angka.',
            'telegram_chat_id.unique' => 'Chat ID Telegram ini sudah terhubung dengan akun lain.',
        ]);

        $user = DB::transaction(function () use ($validated) {
            $telegramConnectedAt = !empty($validated['telegram_chat_id']) ? now() : null;

            $createdUser = User::create([
                'nama' => strip_tags(trim($validated['nama'])),
                'nim_nip' => trim($validated['nim_nip']),
                'email' => strtolower(trim($validated['email'])),
                'password' => Hash::make($validated['password']),
                'prodi_id' => $validated['prodi_id'],
                'no_whatsapp' => !empty($validated['no_whatsapp']) ? strip_tags(trim($validated['no_whatsapp'])) : null,
                'telegram_chat_id' => $validated['telegram_chat_id'] ?? null,
                'telegram_connected_at' => $telegramConnectedAt,
                'role' => ['mahasiswa'],
                'active_role' => 'mahasiswa',
            ]);

            $mhsRole = Role::where('name', 'mahasiswa')->first();
            if ($mhsRole) {
                $createdUser->roles()->syncWithoutDetaching([$mhsRole->id]);
            }

            return $createdUser;
        });

        if (!empty($user->telegram_chat_id)) {
            try {
                $botName = config('services.telegram.bot_username', 'simpresmafasilkom_bot');
                app(TelegramService::class)->sendMessage(
                    $user->telegram_chat_id,
                    implode("\n", [
                        "<b>Pendaftaran Berhasil! 🎉</b>",
                        "",
                        "Halo <b>{$user->nama}</b>,",
                        "Selamat datang di <b>SIMPRESMA Fasilkom UNEJ</b>.",
                        "Akun mahasiswa Anda berhasil didaftarkan dan terhubung dengan bot ini.",
                        "",
                        "Anda akan menerima notifikasi otomatis ketika:",
                        "• Pengajuan prestasi terkirim",
                        "• Status verifikasi diperbarui (Disetujui/Perlu Perbaikan)",
                        "• SK Final konversi telah diterbitkan",
                        "",
                        "— SIMPRESMA @{$botName}",
                    ])
                );
            } catch (\Throwable) {
                // Ignore telegram notification failure during registration
            }
        }

        $token = $user->createToken('simpresma-token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Pendaftaran berhasil. Selamat datang di SIMPRESMA!',
            'data' => [
                'token' => $token,
                'user' => $this->formatUser($user->load(['prodi', 'roles', 'verifikatorProdis.prodi'])),
                'redirect_path' => '/mahasiswa/dashboard',
            ],
        ], 201);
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
