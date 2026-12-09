<?php

namespace Tests\Feature;

use App\Models\BidangLomba;
use App\Models\MatriksKonversi;
use App\Models\Pengajuan;
use App\Models\Prodi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VerifikatorModuleTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $mhsSI;
    protected User $mhsTI;
    protected User $verifSI;
    protected User $verifTI;
    protected User $tendik;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mhsSI = User::where('email', 'mhs.si@fasilkom.unej.ac.id')->first();
        $this->mhsTI = User::where('email', 'mhs.ti@fasilkom.unej.ac.id')->first();
        $this->verifSI = User::where('email', 'verifikator.si@fasilkom.unej.ac.id')->first();
        $this->verifTI = User::where('email', 'verifikator.ti@fasilkom.unej.ac.id')->first();
        $this->tendik = User::where('email', 'tendik@fasilkom.unej.ac.id')->first();
    }

    private function buatPengajuanSI(): int
    {
        Sanctum::actingAs($this->mhsSI);
        $res = $this->postJson('/api/mahasiswa/pengajuan', [
            'no_whatsapp' => '081234567890',
            'nama_lomba' => 'Gemastik XVII 2026',
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'link_sertifikat' => 'https://drive.google.com/sertifikat.pdf',
            'link_poster' => 'https://drive.google.com/poster.pdf',
            'link_sosmed' => 'https://instagram.com/p/prestasi',
        ]);
        $res->assertStatus(201);

        return $res->json('data.id');
    }

    public function test_verifikator_dapat_melihat_pengajuan_scope_prodinya(): void
    {
        $this->buatPengajuanSI();

        Sanctum::actingAs($this->verifSI);
        $this->getJson('/api/verifikator/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.stats.menunggu_verifikasi', 1);

        $res = $this->getJson('/api/verifikator/pengajuan');
        $res->assertStatus(200)
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.items.0.status_code', 'pending');

        $prodiSI = Prodi::where('singkatan', 'SI')->first();
        $this->assertEquals($prodiSI->id, $res->json('data.items.0.prodi_id'));
    }

    public function test_verifikator_ti_tidak_bisa_lihat_atau_proses_pengajuan_si(): void
    {
        $pengajuanId = $this->buatPengajuanSI();

        Sanctum::actingAs($this->verifTI);
        $this->getJson('/api/verifikator/pengajuan')->assertStatus(200)->assertJsonPath('data.meta.total', 0);
        $this->getJson("/api/verifikator/pengajuan/{$pengajuanId}")->assertStatus(403);
        $this->postJson("/api/verifikator/pengajuan/{$pengajuanId}/terima", ['bidang' => 'Komputasi'])->assertStatus(403);
        $this->postJson("/api/verifikator/pengajuan/{$pengajuanId}/tolak", ['feedback_verifikator' => 'Ditolak'])->assertStatus(403);
    }

    public function test_verifikator_wajib_memilih_bidang_saat_terima_jika_belum_ada(): void
    {
        $pengajuanId = $this->buatPengajuanSI();

        Sanctum::actingAs($this->verifSI);
        $this->postJson("/api/verifikator/pengajuan/{$pengajuanId}/terima")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['bidang_id']);

        $bidang = BidangLomba::where('nama', 'Komputasi')->first();
        $this->postJson("/api/verifikator/pengajuan/{$pengajuanId}/terima", [
            'bidang_id' => $bidang->id,
        ])->assertStatus(200)
            ->assertJsonPath('data.status_code', 'diterima')
            ->assertJsonPath('data.bidang', 'Komputasi')
            ->assertJsonPath('data.snapshot_huruf_nilai', 'AB');
    }

    public function test_tolak_wajib_feedback_dan_muncul_di_mode_repair(): void
    {
        $pengajuanId = $this->buatPengajuanSI();

        Sanctum::actingAs($this->verifSI);
        $this->postJson("/api/verifikator/pengajuan/{$pengajuanId}/tolak", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['feedback_verifikator']);

        $this->postJson("/api/verifikator/pengajuan/{$pengajuanId}/tolak", [
            'feedback_verifikator' => 'Dokumen sertifikat belum memenuhi syarat.',
        ])->assertStatus(200)->assertJsonPath('data.status_code', 'ditolak');

        $this->getJson('/api/verifikator/pengajuan?mode=repair')
            ->assertStatus(200)
            ->assertJsonPath('data.meta.total', 1);
    }

    public function test_verifikator_dapat_crud_master_data_sks_dan_nilai(): void
    {
        Sanctum::actingAs($this->verifSI);

        $list = $this->getJson('/api/verifikator/matriks');
        $list->assertStatus(200);
        $this->assertCount(24, $list->json('data'));

        $matriks = MatriksKonversi::where('tingkatan_id', 1)->where('tahapan_id', 2)->first();

        $this->putJson("/api/verifikator/matriks/{$matriks->id}", [
            'sks' => '3–5',
            'nilai' => 'A',
        ])->assertStatus(200)
            ->assertJsonPath('data.min_sks', 3)
            ->assertJsonPath('data.max_sks', 5)
            ->assertJsonPath('data.sks', '3–5')
            ->assertJsonPath('data.nilai', 'A');

        $this->deleteJson("/api/verifikator/matriks/{$matriks->id}?field=sks")
            ->assertStatus(200)
            ->assertJsonPath('data.sks', '-');
    }

    public function test_non_verifikator_tidak_bisa_kelola_matriks_atau_verifikasi(): void
    {
        Sanctum::actingAs($this->mhsSI);
        $this->getJson('/api/verifikator/pengajuan')->assertStatus(403);
        $this->putJson('/api/verifikator/matriks/1', ['sks' => '2–3'])->assertStatus(403);

        Sanctum::actingAs($this->tendik);
        $this->getJson('/api/verifikator/pengajuan')->assertStatus(403);
    }
}
