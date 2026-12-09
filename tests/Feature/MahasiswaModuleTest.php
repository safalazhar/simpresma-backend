<?php

namespace Tests\Feature;

use App\Models\BidangLomba;
use App\Models\BidangMataKuliah;
use App\Models\MataKuliah;
use App\Models\Pengajuan;
use App\Models\Prodi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MahasiswaModuleTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $mhsSI;
    protected User $mhsTI;
    protected User $verifSI;
    protected User $tendik;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mhsSI = User::where('email', 'mhs.si@fasilkom.unej.ac.id')->first();
        $this->mhsTI = User::where('email', 'mhs.ti@fasilkom.unej.ac.id')->first();
        $this->verifSI = User::where('email', 'verifikator.si@fasilkom.unej.ac.id')->first();
        $this->tendik = User::where('email', 'tendik@fasilkom.unej.ac.id')->first();
    }

    public function test_ref_endpoints(): void
    {
        Sanctum::actingAs($this->mhsSI);

        $this->getJson('/api/ref/prodi')->assertStatus(200)->assertJsonCount(3, 'data');
        $this->getJson('/api/ref/tingkatan')->assertStatus(200)->assertJsonCount(6, 'data');
        $this->getJson('/api/ref/tahapan')->assertStatus(200)->assertJsonCount(4, 'data');
        $this->getJson('/api/ref/bidang')->assertStatus(200)->assertJsonCount(7, 'data');

        $this->getJson('/api/ref/matriks?tingkatan_id=1&tahapan_id=2')
            ->assertStatus(200)
            ->assertJsonPath('data.min_sks', 2)
            ->assertJsonPath('data.max_sks', 3)
            ->assertJsonPath('data.huruf_nilai', 'AB');

        $bidang = BidangLomba::where('nama', 'Komputasi')->first();
        $prodiSI = Prodi::where('singkatan', 'SI')->first();
        $res = $this->getJson("/api/ref/mata-kuliah?bidang_id={$bidang->id}&prodi_id={$prodiSI->id}");
        $res->assertStatus(200);
        $this->assertNotEmpty($res->json('data'));
    }

    public function test_submit_pengajuan_with_pdf_upload_and_without_bidang_succeeds(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->mhsSI);

        $res = $this->post('/api/mahasiswa/pengajuan', [
            'nama_tim' => 'Tim Gemastik SI',
            'no_whatsapp' => '081234567890',
            'nama_lomba' => 'Gemastik XVII 2026',
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'file_sertifikat' => UploadedFile::fake()->create('sertifikat.pdf', 512, 'application/pdf'),
            'file_poster' => UploadedFile::fake()->create('poster.pdf', 512, 'application/pdf'),
            'status_surat_tugas_mahasiswa' => true,
            'file_surat_tugas_mahasiswa' => UploadedFile::fake()->create('st_mhs.pdf', 300, 'application/pdf'),
            'status_surat_tugas_dosen' => false,
            'link_sosmed' => 'https://instagram.com/p/gemastik',
        ], ['Accept' => 'application/json']);

        $res->assertStatus(201)
            ->assertJsonPath('data.lomba', 'Gemastik XVII 2026')
            ->assertJsonPath('data.jenis', 'Kelompok')
            ->assertJsonPath('data.bidang', '-')
            ->assertJsonPath('data.status_code', 'pending');

        $pengajuan = Pengajuan::find($res->json('data.id'));
        $this->assertNotNull($pengajuan->file_sertifikat);
        $this->assertNotNull($pengajuan->file_poster);
        Storage::disk('local')->assertExists($pengajuan->file_sertifikat);
    }

    public function test_submit_validations_reject_non_pdf_and_invalid_inputs(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->mhsSI);

        $this->postJson('/api/mahasiswa/pengajuan', [
            'no_whatsapp' => '081234567890',
            'nama_lomba' => 'Lomba Invalid File',
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'file_sertifikat' => UploadedFile::fake()->create('image.png', 100, 'image/png'),
            'link_poster' => 'https://example.com/poster.pdf',
            'link_sosmed' => 'https://instagram.com/p/test',
        ])->assertStatus(422)->assertJsonValidationErrors(['file_sertifikat']);

        $valid = [
            'no_whatsapp' => '081234567890',
            'nama_lomba' => 'Validasi Duplikat',
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'link_sertifikat' => 'https://example.com/sertifikat.pdf',
            'link_poster' => 'https://example.com/poster.pdf',
            'link_sosmed' => 'https://instagram.com/p/valid',
        ];
        $this->postJson('/api/mahasiswa/pengajuan', $valid)->assertStatus(201);
        $this->postJson('/api/mahasiswa/pengajuan', $valid)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nama_lomba']);
    }

    public function test_full_mahasiswa_approve_pilih_matkul_and_download_sk_flow(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->mhsSI);

        $submitRes = $this->postJson('/api/mahasiswa/pengajuan', [
            'no_whatsapp' => '081234567890',
            'nama_lomba' => 'Lomba Nasional UI/UX',
            'tingkatan_id' => 4, // Non Kementerian: Finalis = 2-3 SKS AB, Pemenang = 4-6 SKS A
            'tahapan_id' => 4,   // Pemenang (4-6 SKS, A)
            'link_sertifikat' => 'https://example.com/sertifikat.pdf',
            'link_poster' => 'https://example.com/poster.pdf',
            'link_sosmed' => 'https://instagram.com/p/lomba',
        ]);
        $submitRes->assertStatus(201);
        $id = $submitRes->json('data.id');

        // Verifikator SI approves & assigns Komputasi
        $bidangKomputasi = BidangLomba::where('nama', 'Komputasi')->first();
        Sanctum::actingAs($this->verifSI);
        $this->postJson("/api/verifikator/pengajuan/{$id}/terima", [
            'bidang_id' => $bidangKomputasi->id,
        ])->assertStatus(200)
            ->assertJsonPath('data.status_code', 'diterima')
            ->assertJsonPath('data.snapshot_min_sks', 4)
            ->assertJsonPath('data.snapshot_max_sks', 6)
            ->assertJsonPath('data.snapshot_huruf_nilai', 'A');

        // Mahasiswa tries choosing out-of-range SKS (only 2 SKS, min is 4) -> 422
        Sanctum::actingAs($this->mhsSI);
        $mkPengembangan = MataKuliah::where('prodi_id', $this->mhsSI->prodi_id)->where('nama_mk', 'Pengembangan Aplikasi')->first();
        $mkFrontend = MataKuliah::where('prodi_id', $this->mhsSI->prodi_id)->where('nama_mk', 'Frontend Development')->first();

        $this->postJson("/api/mahasiswa/pengajuan/{$id}/pilih-matkul", [
            'mata_kuliah_ids' => [$mkPengembangan->id], // 2 SKS < min 4
        ])->assertStatus(422)->assertJsonValidationErrors(['mata_kuliah']);

        // Mahasiswa tries choosing course from wrong Prodi -> 422
        $mkTI = MataKuliah::where('prodi_id', $this->mhsTI->prodi_id)->where('nama_mk', 'Frontend Development')->first();
        $this->postJson("/api/mahasiswa/pengajuan/{$id}/pilih-matkul", [
            'mata_kuliah_ids' => [$mkTI->id, $mkPengembangan->id],
        ])->assertStatus(422);

        // Mahasiswa chooses valid 5 SKS (Frontend 3 + Pengembangan 2) -> status becomes terkonversi
        $this->postJson("/api/mahasiswa/pengajuan/{$id}/pilih-matkul", [
            'mata_kuliah_ids' => [$mkFrontend->id, $mkPengembangan->id],
        ])->assertStatus(200)
            ->assertJsonPath('data.status_code', 'terkonversi')
            ->assertJsonPath('data.sks', '5');

        // Tendik uploads final SK PDF
        Sanctum::actingAs($this->tendik);
        $this->post("/api/tendik/pengajuan/{$id}/upload-sk", [
            'file_sk' => UploadedFile::fake()->create('SK_Final_SI.pdf', 400, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('data.skUploaded', true)
            ->assertJsonPath('data.status_label', 'SK Final Tersedia');

        // Mahasiswa downloads SK PDF
        Sanctum::actingAs($this->mhsSI);
        $dl = $this->get("/api/mahasiswa/pengajuan/{$id}/download-sk");
        $dl->assertStatus(200);
        $this->assertEquals('application/pdf', $dl->headers->get('Content-Type'));
    }

    public function test_mahasiswa_can_revise_and_resubmit_rejected_pengajuan(): void
    {
        Sanctum::actingAs($this->mhsSI);
        $res = $this->postJson('/api/mahasiswa/pengajuan', [
            'no_whatsapp' => '081234567890',
            'nama_lomba' => 'Lomba Revisi Test',
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'link_sertifikat' => 'https://example.com/sertifikat-lama.pdf',
            'link_poster' => 'https://example.com/poster.pdf',
            'link_sosmed' => 'https://instagram.com/p/revisi',
        ])->assertStatus(201);

        $id = $res->json('data.id');

        // Verifikator rejects with feedback
        Sanctum::actingAs($this->verifSI);
        $this->postJson("/api/verifikator/pengajuan/{$id}/tolak", [
            'feedback_verifikator' => 'Sertifikat buram, silakan unggah ulang.',
        ])->assertStatus(200)->assertJsonPath('data.status_code', 'ditolak');

        // Mahasiswa revises and resubmits -> status resets to pending
        Sanctum::actingAs($this->mhsSI);
        $rev = $this->postJson("/api/mahasiswa/pengajuan/{$id}/revisi", [
            'nama_lomba' => 'Lomba Revisi Test (Perbaikan)',
            'link_sertifikat' => 'https://example.com/sertifikat-baru.pdf',
        ]);
        $rev->assertStatus(200)
            ->assertJsonPath('data.status_code', 'pending')
            ->assertJsonPath('data.feedback', null)
            ->assertJsonPath('data.lomba', 'Lomba Revisi Test (Perbaikan)');
    }

    public function test_idor_scoping_and_dashboard_endpoints(): void
    {
        Sanctum::actingAs($this->mhsSI);
        $res = $this->postJson('/api/mahasiswa/pengajuan', [
            'no_whatsapp' => '081234567890',
            'nama_lomba' => 'Lomba IDOR Check',
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'link_sertifikat' => 'https://example.com/sertifikat.pdf',
            'link_poster' => 'https://example.com/poster.pdf',
            'link_sosmed' => 'https://instagram.com/p/idor',
        ])->assertStatus(201);
        $id = $res->json('data.id');

        $this->getJson('/api/mahasiswa/dashboard')->assertStatus(200)->assertJsonPath('data.stats.total_pengajuan', 1);
        $this->get("/api/pengajuan/{$id}/dokumen/sertifikat")->assertStatus(200);

        Sanctum::actingAs($this->mhsTI);
        $this->getJson("/api/mahasiswa/pengajuan/{$id}")->assertStatus(403);
        $this->get("/api/pengajuan/{$id}/dokumen/sertifikat")->assertStatus(403);
    }
}
