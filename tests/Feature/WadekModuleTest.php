<?php

namespace Tests\Feature;

use App\Models\BidangLomba;
use App\Models\BidangMataKuliah;
use App\Models\MataKuliah;
use App\Models\Prodi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WadekModuleTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $wadek;
    protected User $mhsSI;
    protected User $verifSI;
    protected User $tendik;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wadek = User::where('email', 'wadek@fasilkom.unej.ac.id')->first();
        $this->mhsSI = User::where('email', 'mhs.si@fasilkom.unej.ac.id')->first();
        $this->verifSI = User::where('email', 'verifikator.si@fasilkom.unej.ac.id')->first();
        $this->tendik = User::where('email', 'tendik@fasilkom.unej.ac.id')->first();
    }

    public function test_wadek_has_read_only_access_to_matriks_and_cannot_mutate_it(): void
    {
        Sanctum::actingAs($this->wadek);
        $res = $this->getJson('/api/wadek/matriks');
        $res->assertStatus(200)->assertJsonCount(24, 'data');

        // Wadek must not have PUT/POST/DELETE on /api/wadek/matriks
        $this->putJson('/api/wadek/matriks', ['min_sks' => 2])->assertStatus(405);
        $this->putJson('/api/wadek/matriks/1', ['min_sks' => 2])->assertStatus(404);
    }

    public function test_wadek_access_management_grant_and_revoke_roles(): void
    {
        Sanctum::actingAs($this->wadek);

        $list = $this->getJson('/api/wadek/accounts');
        $list->assertStatus(200);

        // Grant Tendik role to verifSI
        $this->postJson("/api/wadek/accounts/{$this->verifSI->id}/roles", [
            'role' => 'Tendik',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $this->verifSI->refresh();
        $this->assertTrue($this->verifSI->hasRole('tendik'));

        // Revoke Tendik role from verifSI
        $this->deleteJson("/api/wadek/accounts/{$this->verifSI->id}/roles/Tendik")
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        // Cannot revoke last active role (min 1 active role required)
        $this->deleteJson("/api/wadek/accounts/{$this->verifSI->id}/roles/Verifikator")
            ->assertStatus(422);

        // Cannot manage Wadek role via access management
        $this->postJson("/api/wadek/accounts/{$this->wadek->id}/roles", ['role' => 'Tendik'])
            ->assertStatus(403);
    }

    public function test_wadek_dapat_crud_bidang_dan_pemetaan_mata_kuliah(): void
    {
        Sanctum::actingAs($this->wadek);

        $createBidang = $this->postJson('/api/wadek/bidang', [
            'nama' => 'Robotika',
            'keterangan' => 'Kompetisi robotik nasional dan internasional',
        ]);
        $createBidang->assertStatus(201);
        $bidangId = $createBidang->json('data.id');

        $this->putJson("/api/wadek/bidang/{$bidangId}", [
            'nama' => 'Robotika & IoT',
        ])->assertStatus(200)->assertJsonPath('data.nama', 'Robotika & IoT');

        $prodiSI = Prodi::where('singkatan', 'SI')->first();
        $mk = MataKuliah::where('prodi_id', $prodiSI->id)->first();

        $mapRes = $this->postJson('/api/wadek/bidang-mata-kuliah', [
            'bidang_id' => $bidangId,
            'mata_kuliah_id' => $mk->id,
        ]);
        $mapRes->assertStatus(201);
        $mappingId = $mapRes->json('data.id');

        // Duplicate mapping rejected
        $this->postJson('/api/wadek/bidang-mata-kuliah', [
            'bidang_id' => $bidangId,
            'mata_kuliah_id' => $mk->id,
        ])->assertStatus(422);

        $this->deleteJson("/api/wadek/bidang-mata-kuliah/{$mappingId}")->assertStatus(200);
        $this->deleteJson("/api/wadek/bidang/{$bidangId}")->assertStatus(200);
    }

    public function test_wadek_monitoring_rekap_konversi_performa_dan_export(): void
    {
        Sanctum::actingAs($this->wadek);

        $this->getJson('/api/wadek/dashboard')->assertStatus(200)->assertJsonStructure([
            'success',
            'data' => ['stats', 'status_distribution', 'prodi_distribution', 'recent'],
        ]);
        $this->getJson('/api/wadek/monitoring')->assertStatus(200);
        $this->getJson('/api/wadek/rekap')->assertStatus(200)->assertJsonStructure([
            'success',
            'data' => ['total', 'per_bidang', 'per_tingkatan'],
        ]);
        $this->getJson('/api/wadek/konversi')->assertStatus(200);
        $this->getJson('/api/wadek/performa-verifikator')->assertStatus(200);

        $export = $this->get('/api/wadek/export?format=xlsx');
        $export->assertStatus(200);
    }

    public function test_non_wadek_tidak_bisa_akses_endpoint_wadek(): void
    {
        Sanctum::actingAs($this->mhsSI);
        $this->getJson('/api/wadek/dashboard')->assertStatus(403);
        $this->getJson('/api/wadek/accounts')->assertStatus(403);

        Sanctum::actingAs($this->verifSI);
        $this->postJson('/api/wadek/bidang', ['nama' => 'Test'])->assertStatus(403);
    }
}
