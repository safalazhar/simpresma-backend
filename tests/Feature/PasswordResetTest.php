<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_forgot_password_sends_a_frontend_reset_link(): void
    {
        Notification::fake();
        $user = User::where('email', 'mahasiswa@fasilkom.unej.ac.id')->firstOrFail();

        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])
            ->assertOk()
            ->assertJsonPath('success', true);

        Notification::assertSentTo(
            $user,
            ResetPasswordNotification::class,
            function (ResetPasswordNotification $notification) use ($user): bool {
                $url = $notification->toMail($user)->actionUrl;
                $query = [];
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

                return str_starts_with($url, rtrim(config('services.frontend_url'), '/') . '/reset-password?')
                    && !empty($query['token'])
                    && ($query['email'] ?? null) === $user->email;
            }
        );
    }

    public function test_password_can_be_reset_with_a_valid_token(): void
    {
        $user = User::where('email', 'mahasiswa@fasilkom.unej.ac.id')->firstOrFail();
        $token = Password::createToken($user);

        $this->postJson('/api/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertOk()
            ->assertJsonPath('success', true);

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
    }

    public function test_forgot_password_does_not_disclose_unknown_email(): void
    {
        $this->postJson('/api/auth/forgot-password', ['email' => 'unknown@example.com'])
            ->assertOk()
            ->assertJsonPath('message', 'Jika email terdaftar, tautan untuk mengatur ulang password akan dikirim.');
    }
}
