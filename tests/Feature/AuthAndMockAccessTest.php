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

        $emails = [
            ['mahasiswa@fasilkom.unej.ac.id', '/mahasiswa/dashboard'],
            ['verifikator@fasilkom.unej.ac.id', '/verifikator/dashboard'],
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
        $multi = User::where('email', 'multi@test.com')->first();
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
        $verif = User::where('email', 'verifikator@fasilkom.unej.ac.id')->first();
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
}
