<?php

namespace Tests\Feature;

use App\Models\Pengajuan;
use App\Models\User;
use Database\Seeders\DemoPengajuanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthAndMockAccessTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_mock_accounts_and_mock_login_work_for_all_5_roles(): void
    {
        $accounts = $this->getJson('/api/auth/mock-accounts');
        $accounts->assertStatus(200)->assertJsonPath('success', true);
        $accounts->assertJsonMissing(['email' => 'multi@fasilkom.unej.ac.id']);

        $emails = [
            ['mahasiswa@fasilkom.unej.ac.id', '/mahasiswa/dashboard'],
            ['verifikator.ti@fasilkom.unej.ac.id', '/verifikator/dashboard'],
            ['tendik@fasilkom.unej.ac.id', '/tendik/data-prestasi'],
            ['wadek@fasilkom.unej.ac.id', '/wadek/dashboard'],
            ['kaprodi.si@fasilkom.unej.ac.id', '/kaprodi/dashboard'],
        ];

        foreach ($emails as [$email, $expectedPath]) {
            $res = $this->postJson('/api/auth/mock-login', ['email' => $email]);
            $res->assertStatus(200)
                ->assertJsonPath('data.redirect_path', $expectedPath);
            $this->assertNotEmpty($res->json('data.token'));
        }
    }

    public function test_switch_role_works_for_multi_role_and_is_blocked_for_wadek(): void
    {
        $multi = User::where('email', 'verifikator.si@fasilkom.unej.ac.id')->firstOrFail();
        $multi->assignRole('tendik');
        Sanctum::actingAs($multi);

        $this->postJson('/api/auth/switch-role', ['role' => 'tendik'])
            ->assertStatus(200)
            ->assertJsonPath('data.active_role', 'tendik')
            ->assertJsonPath('data.redirect_path', '/tendik/data-prestasi');

        $this->postJson('/api/auth/switch-role', ['role' => 'wadek'])
            ->assertStatus(403);

        $wadek = User::where('email', 'wadek@fasilkom.unej.ac.id')->first();
        Sanctum::actingAs($wadek);
        $this->postJson('/api/auth/switch-role', ['role' => 'verifikator'])
            ->assertStatus(403);
    }

    public function test_profile_can_be_updated_without_role_elevation(): void
    {
        $verif = User::where('email', 'verifikator.ti@fasilkom.unej.ac.id')->first();
        Sanctum::actingAs($verif);

        $res = $this->putJson('/api/auth/profile', [
            'nama' => 'Dosen Verifikator Baru',
            'no_whatsapp' => '081299998888',
            'role' => ['wadek'],
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('data.nama', 'Dosen Verifikator Baru')
            ->assertJsonPath('data.no_whatsapp', '081299998888');

        $verif->refresh();
        $this->assertFalse($verif->hasRole('wadek'));
    }

    public function test_demo_pengajuan_seeder_populates_exact_simpresma_fe_demo_records(): void
    {
        $this->seed(DemoPengajuanSeeder::class);

        $this->assertEquals(13, Pengajuan::count());
        $this->assertDatabaseHas('pengajuan', ['nama_lomba' => 'Gemastik']);
        $this->assertDatabaseHas('pengajuan', ['nama_lomba' => 'Program Kreativitas Mahasiswa', 'status' => 'diterima']);
        $this->assertDatabaseHas('pengajuan', ['nama_lomba' => 'Gemastik XVII — Pengembangan Perangkat Lunak', 'sk_uploaded' => 1]);
    }

    public function test_user_registration_succeeds_with_valid_data_and_assigns_mahasiswa_role(): void
    {
        $payload = [
            'nama' => 'Budi Santoso',
            'nim_nip' => '242410101999',
            'email' => 'budi.santoso@mail.unej.ac.id',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'prodi_id' => 1,
            'no_whatsapp' => '081234567890',
            'telegram_chat_id' => '123456789',
        ];

        $res = $this->postJson('/api/auth/register', $payload);

        $res->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.nama', 'Budi Santoso')
            ->assertJsonPath('data.user.email', 'budi.santoso@mail.unej.ac.id')
            ->assertJsonPath('data.user.active_role', 'mahasiswa')
            ->assertJsonPath('data.redirect_path', '/mahasiswa/dashboard');

        $this->assertNotEmpty($res->json('data.token'));
        $this->assertDatabaseHas('users', [
            'email' => 'budi.santoso@mail.unej.ac.id',
            'nim_nip' => '242410101999',
            'active_role' => 'mahasiswa',
            'telegram_chat_id' => '123456789',
        ]);
    }

    public function test_user_registration_fails_with_duplicate_nim_or_email(): void
    {
        $payload = [
            'nama' => 'Budi Duplikat',
            'nim_nip' => '242410101079', // NIM Chelsea (already exists)
            'email' => 'mahasiswa@fasilkom.unej.ac.id', // Already exists
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'prodi_id' => 1,
        ];

        $res = $this->postJson('/api/auth/register', $payload);
        $res->assertStatus(422)
            ->assertJsonValidationErrors(['nim_nip', 'email']);
    }
}
