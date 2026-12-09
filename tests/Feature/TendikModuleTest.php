<?php

namespace Tests\Feature;

use App\Models\BidangLomba;
use App\Models\MataKuliah;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TendikModuleTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $mhsSI;
    protected User $verifSI;
    protected User $tendik;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mhsSI = User::where('email', 'mhs.si@fasilkom.unej.ac.id')->first();
        $this->verifSI = User::where('email', 'verifikator.si@fasilkom.unej.ac.id')->first();
        $this->tendik = User::where('email', 'tendik@fasilkom.unej.ac.id')->first();
    }

    private function buatPengajuanTerkonversi(): array
    {
        Sanctum::actingAs($this->mhsSI);
        $res = $this->postJson('/api/mahasiswa/pengajuan', [
            'no_whatsapp' => '081234567890',
            'nama_lomba' => 'Gemastik XVII 2026',
            'tingkatan_id' => 1,
            'tahapan_id' => 2, // 2-3 SKS, AB
            'link_sertifikat' => 'https://drive.google.com/sertifikat.pdf',
            'link_poster' => 'https://drive.google.com/poster.pdf',
            'link_sosmed' => 'https://instagram.com/p/prestasi',
        ]);
        $res->assertStatus(201);
        $id = $res->json('data.id');

        $bidang = BidangLomba::where('nama', 'Komputasi')->first();
        Sanctum::actingAs($this->verifSI);
        $this->postJson("/api/verifikator/pengajuan/{$id}/terima", [
            'bidang_id' => $bidang->id,
        ])->assertStatus(200);

        $mk = MataKuliah::where('prodi_id', $this->mhsSI->prodi_id)
            ->where('nama_mk', 'Frontend Development')
            ->first();

        Sanctum::actingAs($this->mhsSI);
        $this->postJson("/api/mahasiswa/pengajuan/{$id}/pilih-matkul", [
            'mata_kuliah_ids' => [$mk->id],
        ])->assertStatus(200);

        return [$id, $mk->id, 'AB'];
    }

    public function test_tendik_dashboard_monitoring_dan_read_only_detail(): void
    {
        [$id] = $this->buatPengajuanTerkonversi();

        Sanctum::actingAs($this->tendik);
        $this->getJson('/api/tendik/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.stats.siap_dibuatkan_sk', 1);

        $this->getJson('/api/tendik/monitoring')
            ->assertStatus(200)
            ->assertJsonPath('data.stats.menunggu_sk', 1);

        $this->getJson("/api/tendik/pengajuan/{$id}")
            ->assertStatus(200)
            ->assertJsonPath('data.status_code', 'terkonversi')
            ->assertJsonPath('data.skUploaded', false);
    }

    public function test_tendik_dapat_upload_sk_pdf_tanpa_ubah_data_konversi(): void
    {
        Storage::fake('local');
        [$id] = $this->buatPengajuanTerkonversi();

        Sanctum::actingAs($this->tendik);
        $res = $this->post("/api/tendik/pengajuan/{$id}/upload-sk", [
            'file_sk' => UploadedFile::fake()->create('SK_Konversi_SI.pdf', 300, 'application/pdf'),
            'catatan_tendik' => 'SK ditandatangani Dekan.',
        ], ['Accept' => 'application/json']);

        $res->assertStatus(200)
            ->assertJsonPath('data.skUploaded', true)
            ->assertJsonPath('data.skFileName', 'SK_Konversi_SI.pdf')
            ->assertJsonPath('data.status_label', 'SK Final Tersedia');

        $pengajuan = Pengajuan::find($id);
        $this->assertTrue($pengajuan->sk_uploaded);
        $this->assertEquals($this->tendik->id, $pengajuan->tendik_id);
        Storage::disk('local')->assertExists($pengajuan->file_sk_konversi);
    }

    public function test_tendik_finalisasi_validasi_nilai_strict(): void
    {
        [$id, $mkId, $snapshot] = $this->buatPengajuanTerkonversi();

        Sanctum::actingAs($this->tendik);
        $this->postJson("/api/tendik/pengajuan/{$id}/finalisasi", [
            'nilai_per_mk' => [['mk_id' => $mkId, 'huruf_nilai' => 'A']],
        ])->assertStatus(422)->assertJsonValidationErrors(['nilai_per_mk']);

        $this->postJson("/api/tendik/pengajuan/{$id}/finalisasi", [
            'nilai_per_mk' => [['mk_id' => $mkId, 'huruf_nilai' => $snapshot]],
            'link_sk_konversi' => 'https://siakad.unej.ac.id/sk/1.pdf',
        ])->assertStatus(200)->assertJsonPath('data.status_code', 'selesai');
    }

    public function test_tendik_cannot_upload_sk_for_pending_submission(): void
    {
        Sanctum::actingAs($this->mhsSI);
        $res = $this->postJson('/api/mahasiswa/pengajuan', [
            'no_whatsapp' => '081234567890',
            'nama_lomba' => 'Lomba Masih Pending',
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'link_sertifikat' => 'https://example.com/sertifikat.pdf',
            'link_poster' => 'https://example.com/poster.pdf',
            'link_sosmed' => 'https://instagram.com/p/test',
        ]);
        $id = $res->json('data.id');

        Sanctum::actingAs($this->tendik);
        $this->postJson("/api/tendik/pengajuan/{$id}/upload-sk", [
            'sk_file_name' => 'SK.pdf',
        ])->assertStatus(422);
    }

    public function test_non_tendik_cannot_access_tendik_endpoints(): void
    {
        Sanctum::actingAs($this->mhsSI);
        $this->getJson('/api/tendik/pengajuan')->assertStatus(403);

        Sanctum::actingAs($this->verifSI);
        $this->getJson('/api/tendik/pengajuan')->assertStatus(403);
    }
}
