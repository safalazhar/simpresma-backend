<?php

namespace Tests\Feature;

use App\Models\BidangLomba;
use App\Models\MataKuliah;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class KaprodiModuleTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $kaprodiSI;
    protected User $kaprodiTI;
    protected User $mhsSI;
    protected User $mhsTI;
    protected User $verifSI;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kaprodiSI = User::where('email', 'kaprodi.si@fasilkom.unej.ac.id')->first();
        $this->kaprodiTI = User::where('email', 'kaprodi.ti@fasilkom.unej.ac.id')->first();
        $this->mhsSI = User::where('email', 'mhs.si@fasilkom.unej.ac.id')->first();
        $this->mhsTI = User::where('email', 'mhs.ti@fasilkom.unej.ac.id')->first();
        $this->verifSI = User::where('email', 'verifikator.si@fasilkom.unej.ac.id')->first();
    }

    private function createSubmission(User $student, string $name): int
    {
        Sanctum::actingAs($student);
        $res = $this->postJson('/api/mahasiswa/pengajuan', [
            'no_whatsapp' => '081234567890',
            'nama_lomba' => $name,
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'link_sertifikat' => 'https://example.com/sertifikat.pdf',
            'link_poster' => 'https://example.com/poster.pdf',
            'link_sosmed' => 'https://instagram.com/p/test',
        ]);
        $res->assertStatus(201);

        return $res->json('data.id');
    }

    public function test_kaprodi_hanya_melihat_data_prodinya_sendiri(): void
    {
        $siId = $this->createSubmission($this->mhsSI, 'Prestasi SI Kaprodi');
        $tiId = $this->createSubmission($this->mhsTI, 'Prestasi TI Kaprodi');

        Sanctum::actingAs($this->kaprodiSI);
        $this->getJson('/api/kaprodi/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.stats.total_pengajuan', 1);

        $mon = $this->getJson('/api/kaprodi/monitoring');
        $mon->assertStatus(200)->assertJsonPath('data.meta.total', 1);
        $this->assertEquals($siId, $mon->json('data.items.0.id'));

        // Cross-prodi IDOR blocked with 403
        $this->getJson("/api/kaprodi/monitoring/{$tiId}")->assertStatus(403);
        $this->getJson('/api/kaprodi/monitoring?prodi=TI')->assertStatus(403);
        $this->getJson('/api/kaprodi/export?prodi=TI')->assertStatus(403);
    }

    public function test_kaprodi_rekap_konversi_performa_matriks_dan_export(): void
    {
        $siId = $this->createSubmission($this->mhsSI, 'Prestasi Konversi SI');

        $bidang = BidangLomba::where('nama', 'Komputasi')->first();
        Sanctum::actingAs($this->verifSI);
        $this->postJson("/api/verifikator/pengajuan/{$siId}/terima", [
            'bidang_id' => $bidang->id,
        ])->assertStatus(200);

        $mk = MataKuliah::where('prodi_id', $this->mhsSI->prodi_id)
            ->where('nama_mk', 'Frontend Development')
            ->first();
        Sanctum::actingAs($this->mhsSI);
        $this->postJson("/api/mahasiswa/pengajuan/{$siId}/pilih-matkul", [
            'mata_kuliah_ids' => [$mk->id],
        ])->assertStatus(200);

        Sanctum::actingAs($this->kaprodiSI);
        $this->getJson('/api/kaprodi/rekap')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1);

        $this->getJson('/api/kaprodi/konversi')
            ->assertStatus(200)
            ->assertJsonPath('data.meta.total', 1);

        $perf = $this->getJson('/api/kaprodi/performa-verifikator');
        $perf->assertStatus(200);
        $first = $perf->json('data.0');
        $this->assertArrayHasKey('sudah_diproses', $first);
        $this->assertArrayHasKey('backlog', $first);
        $this->assertArrayNotHasKey('rasio_persetujuan', $first);
        $this->assertArrayNotHasKey('rasio_penolakan', $first);

        $this->getJson('/api/kaprodi/matriks')->assertStatus(200)->assertJsonCount(24, 'data');
        $this->get('/api/kaprodi/export?format=xlsx')->assertStatus(200);
    }

    public function test_non_kaprodi_cannot_access_kaprodi_endpoints(): void
    {
        Sanctum::actingAs($this->mhsSI);
        $this->getJson('/api/kaprodi/dashboard')->assertStatus(403);
    }
}
