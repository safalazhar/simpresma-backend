<?php

namespace Tests\Feature;

use App\Models\BidangLomba;
use App\Models\BidangMataKuliah;
use App\Models\MataKuliah;
use App\Models\MatriksKonversi;
use App\Models\Pengajuan;
use App\Models\PengajuanMataKuliah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $mhsSI;
    protected User $mhsTI;
    protected User $verifSI;
    protected User $verifTI;
    protected User $tendik;
    protected User $wadek;
    protected User $kaprodiSI;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mhsSI = User::where('email', 'mhs.si@fasilkom.unej.ac.id')->first();
        $this->mhsTI = User::where('email', 'mhs.ti@fasilkom.unej.ac.id')->first();
        $this->verifSI = User::where('email', 'verifikator.si@fasilkom.unej.ac.id')->first();
        $this->verifTI = User::where('email', 'verifikator.ti@fasilkom.unej.ac.id')->first();
        $this->tendik = User::where('email', 'tendik@fasilkom.unej.ac.id')->first();
        $this->wadek = User::where('email', 'wadek@fasilkom.unej.ac.id')->first();
        $this->kaprodiSI = User::where('email', 'kaprodi.si@fasilkom.unej.ac.id')->first();
    }

    private function getValidMkForMahasiswa(User $mahasiswa, string $namaBidang): MataKuliah
    {
        $bidang = BidangLomba::where('nama', $namaBidang)->first();
        $mk = BidangMataKuliah::where('bidang_id', $bidang->id)
            ->where('is_active', 1)
            ->whereHas('mataKuliah', fn ($q) => $q->where('prodi_id', $mahasiswa->prodi_id)->where('is_active', 1))
            ->first()
            ?->mataKuliah;

        $this->assertNotNull($mk);
        return $mk;
    }

    private function submitValidPengajuan(User $mahasiswa, string $namaLomba = 'Lomba Hardening'): Pengajuan
    {
        Sanctum::actingAs($mahasiswa);

        $bidang = BidangLomba::where('nama', 'Komputasi')->first();
        $mk = $this->getValidMkForMahasiswa($mahasiswa, 'Komputasi');

        $res = $this->postJson('/api/mahasiswa/pengajuan', [
            'no_whatsapp' => '081234567890',
            'semester' => 6,
            'nama_lomba' => $namaLomba,
            'bidang_id' => $bidang->id,
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'mata_kuliah_ids' => [$mk->id],
            'link_sertifikat' => 'https://example.com/sertifikat.pdf',
            'link_surat_tugas_mahasiswa' => 'https://example.com/st-mhs.pdf',
            'link_surat_tugas_dosen' => 'https://example.com/st-dsn.pdf',
            'link_poster' => 'https://example.com/poster.pdf',
            'link_sosmed' => 'https://example.com/sosmed',
            'status_surat_tugas_mahasiswa' => 1,
            'status_surat_tugas_dosen' => 1,
        ]);

        $res->assertStatus(201);
        return Pengajuan::find($res->json('data.id'));
    }

    public function test_unauthenticated_requests_return_401(): void
    {
        $protectedEndpoints = [
            ['GET', '/api/auth/me'],
            ['POST', '/api/auth/logout'],
            ['PUT', '/api/auth/profile'],
            ['POST', '/api/auth/switch-role'],
            ['GET', '/api/mahasiswa/pengajuan'],
            ['POST', '/api/mahasiswa/pengajuan'],
            ['GET', '/api/verifikator/pengajuan'],
            ['GET', '/api/verifikator/matriks'],
            ['GET', '/api/tendik/pengajuan'],
            ['GET', '/api/wadek/dashboard'],
            ['GET', '/api/wadek/accounts'],
            ['GET', '/api/wadek/bidang'],
            ['GET', '/api/kaprodi/dashboard'],
            ['GET', '/api/dashboard/statistik'],
            ['GET', '/api/direktori-verifikator'],
        ];

        foreach ($protectedEndpoints as [$method, $uri]) {
            $this->json($method, $uri)->assertStatus(401)->assertJsonPath('success', false);
        }
    }

    public function test_role_isolation_across_all_5_roles(): void
    {
        Sanctum::actingAs($this->mhsSI);
        $this->getJson('/api/verifikator/pengajuan')->assertStatus(403);
        $this->getJson('/api/tendik/pengajuan')->assertStatus(403);
        $this->getJson('/api/wadek/dashboard')->assertStatus(403);
        $this->getJson('/api/kaprodi/dashboard')->assertStatus(403);

        Sanctum::actingAs($this->verifSI);
        $this->getJson('/api/mahasiswa/pengajuan')->assertStatus(403);
        $this->getJson('/api/tendik/pengajuan')->assertStatus(403);
        $this->getJson('/api/wadek/accounts')->assertStatus(403);
        $this->getJson('/api/kaprodi/dashboard')->assertStatus(403);

        Sanctum::actingAs($this->tendik);
        $this->getJson('/api/mahasiswa/pengajuan')->assertStatus(403);
        $this->getJson('/api/verifikator/pengajuan')->assertStatus(403);
        $this->getJson('/api/wadek/accounts')->assertStatus(403);
        $this->getJson('/api/kaprodi/dashboard')->assertStatus(403);

        Sanctum::actingAs($this->kaprodiSI);
        $this->getJson('/api/mahasiswa/pengajuan')->assertStatus(403);
        $this->getJson('/api/verifikator/pengajuan')->assertStatus(403);
        $this->getJson('/api/tendik/pengajuan')->assertStatus(403);
        $this->getJson('/api/wadek/accounts')->assertStatus(403);
    }

    public function test_cannot_submit_mata_kuliah_from_other_prodi_or_wrong_bidang(): void
    {
        Sanctum::actingAs($this->mhsSI);

        $bidangKomputasi = BidangLomba::where('nama', 'Komputasi')->first();
        $mkTI = BidangMataKuliah::where('bidang_id', $bidangKomputasi->id)
            ->where('is_active', 1)
            ->whereHas('mataKuliah', fn ($q) => $q->where('prodi_id', $this->mhsTI->prodi_id))
            ->first()
            ?->mataKuliah;

        $this->assertNotNull($mkTI);

        $this->postJson('/api/mahasiswa/pengajuan', [
            'no_whatsapp' => '081234567890',
            'nama_lomba' => 'Lomba Cross Prodi MK',
            'bidang_id' => $bidangKomputasi->id,
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'mata_kuliah_ids' => [$mkTI->id],
            'link_sertifikat' => 'https://example.com/sertifikat.pdf',
            'link_poster' => 'https://example.com/poster.pdf',
            'link_sosmed' => 'https://example.com/sosmed',
        ])->assertStatus(422)->assertJsonValidationErrors(['mata_kuliah_ids']);

        $bidangSeni = BidangLomba::where('nama', 'Seni')->first();
        $mkSeni = $this->getValidMkForMahasiswa($this->mhsSI, 'Seni');

        $this->postJson('/api/mahasiswa/pengajuan', [
            'no_whatsapp' => '081234567890',
            'nama_lomba' => 'Lomba Wrong Bidang MK',
            'bidang_id' => $bidangKomputasi->id,
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'mata_kuliah_ids' => [$mkSeni->id],
            'link_sertifikat' => 'https://example.com/sertifikat.pdf',
            'link_poster' => 'https://example.com/poster.pdf',
            'link_sosmed' => 'https://example.com/sosmed',
        ])->assertStatus(422)->assertJsonValidationErrors(['mata_kuliah_ids']);
    }

    public function test_404_when_resource_not_found(): void
    {
        Sanctum::actingAs($this->mhsSI);
        $this->getJson('/api/mahasiswa/pengajuan/999999')->assertStatus(404);

        Sanctum::actingAs($this->verifSI);
        $this->getJson('/api/verifikator/pengajuan/999999')->assertStatus(404);

        Sanctum::actingAs($this->tendik);
        $this->getJson('/api/tendik/pengajuan/999999')->assertStatus(404);

        Sanctum::actingAs($this->wadek);
        $this->deleteJson('/api/wadek/bidang/999999')->assertStatus(404);
    }

    public function test_snapshot_matriks_is_immutable_after_verifikator_updates(): void
    {
        $pengajuan = $this->submitValidPengajuan($this->mhsSI, 'Lomba Immutability Test');

        $this->assertEquals(2, $pengajuan->snapshot_min_sks);
        $this->assertEquals(3, $pengajuan->snapshot_max_sks);
        $this->assertEquals('AB', $pengajuan->snapshot_huruf_nilai);

        Sanctum::actingAs($this->verifSI);
        $matriks = MatriksKonversi::where('tingkatan_id', 1)->where('tahapan_id', 2)->first();
        $this->putJson("/api/verifikator/matriks/{$matriks->id}", [
            'min_sks' => 4,
            'max_sks' => 6,
            'huruf_nilai' => 'A',
        ])->assertStatus(200);

        $pengajuan->refresh();
        $this->assertEquals(2, $pengajuan->snapshot_min_sks);
        $this->assertEquals(3, $pengajuan->snapshot_max_sks);
        $this->assertEquals('AB', $pengajuan->snapshot_huruf_nilai);
    }

    public function test_full_lifecycle_data_integrity_and_timestamps(): void
    {
        $pengajuan = $this->submitValidPengajuan($this->mhsSI, 'Lomba Lifecycle Complete');
        $this->assertEquals('pending', $pengajuan->status);

        $pivot = PengajuanMataKuliah::where('pengajuan_id', $pengajuan->id)->first();
        $this->assertNotNull($pivot);
        $this->assertNull($pivot->huruf_nilai);

        Sanctum::actingAs($this->verifSI);
        $this->postJson("/api/verifikator/pengajuan/{$pengajuan->id}/terima")->assertStatus(200);

        $pengajuan->refresh();
        $this->assertEquals('diterima', $pengajuan->status);
        $this->assertEquals($this->verifSI->id, $pengajuan->verifikator_id);
        $this->assertNotNull($pengajuan->verified_at);

        Sanctum::actingAs($this->tendik);
        $this->postJson("/api/tendik/pengajuan/{$pengajuan->id}/finalisasi", [
            'nilai_per_mk' => [
                ['mk_id' => $pivot->mata_kuliah_id, 'huruf_nilai' => $pengajuan->snapshot_huruf_nilai],
            ],
            'link_sk_konversi' => 'https://siakad.example.com/sk/123.pdf',
        ])->assertStatus(200);

        $pengajuan->refresh();
        $this->assertEquals('selesai', $pengajuan->status);
        $this->assertEquals($this->tendik->id, $pengajuan->tendik_id);
        $this->assertNotNull($pengajuan->processed_at);

        $pivot->refresh();
        $this->assertEquals($pengajuan->snapshot_huruf_nilai, $pivot->huruf_nilai);
    }
}
