<?php

namespace Tests\Feature;

use App\Models\BidangLomba;
use App\Models\Prodi;
use App\Models\User;
use App\Models\VerifikatorProdi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SharedModuleTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $mhsSI;
    protected User $mhsTI;
    protected User $verifSI;
    protected User $tendik;
    protected User $wadek;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mhsSI = User::where('email', 'mhs.si@fasilkom.unej.ac.id')->first();
        $this->mhsTI = User::where('email', 'mhs.ti@fasilkom.unej.ac.id')->first();
        $this->verifSI = User::where('email', 'verifikator.si@fasilkom.unej.ac.id')->first();
        $this->tendik = User::where('email', 'tendik@fasilkom.unej.ac.id')->first();
        $this->wadek = User::where('email', 'wadek@fasilkom.unej.ac.id')->first();
    }

    private function submitPengajuan(User $mahasiswa, string $namaLomba): int
    {
        Sanctum::actingAs($mahasiswa);
        $res = $this->postJson('/api/mahasiswa/pengajuan', [
            'no_whatsapp' => '081234567890',
            'nama_lomba' => $namaLomba,
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'link_sertifikat' => 'https://drive.google.com/sertifikat.pdf',
            'link_poster' => 'https://drive.google.com/poster.pdf',
            'link_sosmed' => 'https://instagram.com/p/prestasi',
        ]);
        $res->assertStatus(201);

        return $res->json('data.id');
    }

    public function test_statistik_kosong_ketika_belum_ada_pengajuan(): void
    {
        Sanctum::actingAs($this->wadek);
        $res = $this->getJson('/api/dashboard/statistik');

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.grand_total', 0);

        $this->assertCount(3, $res->json('data.per_prodi'));
    }

    public function test_statistik_persentase_dan_breakdown_dihitung_benar(): void
    {
        $id1 = $this->submitPengajuan($this->mhsSI, 'Lomba SI 1');
        $this->submitPengajuan($this->mhsSI, 'Lomba SI 2');
        $this->submitPengajuan($this->mhsTI, 'Lomba TI 1');

        $bidang = BidangLomba::where('nama', 'Komputasi')->first();
        Sanctum::actingAs($this->verifSI);
        $this->postJson("/api/verifikator/pengajuan/{$id1}/terima", ['bidang_id' => $bidang->id])->assertStatus(200);

        Sanctum::actingAs($this->wadek);
        $res = $this->getJson('/api/dashboard/statistik');
        $res->assertStatus(200)->assertJsonPath('data.grand_total', 3);

        $perProdi = collect($res->json('data.per_prodi'))->keyBy('prodi');
        $this->assertEquals(2, $perProdi['SI']['total']);
        $this->assertEquals(66.67, $perProdi['SI']['persentase']);
        $this->assertEquals(1, $perProdi['SI']['by_status']['diterima']);
        $this->assertEquals(1, $perProdi['SI']['by_status']['pending']);
        $this->assertEquals(1, $perProdi['TI']['total']);
    }

    public function test_direktori_verifikator_muncul_dan_terupdate_saat_dicabut(): void
    {
        Sanctum::actingAs($this->mhsSI);
        $res = $this->getJson('/api/direktori-verifikator');
        $res->assertStatus(200)->assertJsonCount(3, 'data');

        $prodiSI = Prodi::where('singkatan', 'SI')->first();
        $vp = VerifikatorProdi::where('user_id', $this->verifSI->id)
            ->where('prodi_id', $prodiSI->id)
            ->where('is_active', 1)
            ->first();

        Sanctum::actingAs($this->wadek);
        $this->deleteJson("/api/wadek/verifikator/{$vp->id}")->assertStatus(200);

        $after = $this->getJson('/api/direktori-verifikator')->assertStatus(200);
        $data = collect($after->json('data'))->keyBy('prodi');
        $verifIds = collect($data['SI']['verifikators'])->pluck('user_id')->toArray();
        $this->assertNotContains($this->verifSI->id, $verifIds);
    }
}
