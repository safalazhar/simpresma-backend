<?php

namespace Tests\Feature;

use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $mhsSI;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mhsSI = User::where('email', 'mhs.si@fasilkom.unej.ac.id')->first();
    }

    public function test_api_responses_include_security_headers(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'mhs.si@fasilkom.unej.ac.id',
            'password' => 'password',
        ]);

        $response->assertStatus(200);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-XSS-Protection', '1; mode=block');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_ssrf_urls_are_rejected(): void
    {
        Sanctum::actingAs($this->mhsSI);

        $response = $this->postJson('/api/mahasiswa/pengajuan', [
            'no_whatsapp' => '081234567890',
            'nama_lomba' => 'Lomba Anti SSRF',
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'link_sertifikat' => 'http://127.0.0.1/malicious.pdf',
            'link_poster' => 'http://localhost/poster.pdf',
            'link_sosmed' => 'https://example.com/sosmed',
        ]);
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['link_sertifikat', 'link_poster']);
    }

    public function test_xss_inputs_are_sanitized(): void
    {
        Sanctum::actingAs($this->mhsSI);

        $res = $this->postJson('/api/mahasiswa/pengajuan', [
            'no_whatsapp' => '081234567890',
            'nama_lomba' => '<script>alert("xss")</script>Lomba Clean Name',
            'nama_tim' => '<b>Tim Hore</b>',
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'link_sertifikat' => 'https://example.com/sertifikat.pdf',
            'link_poster' => 'https://example.com/poster.pdf',
            'link_sosmed' => 'https://example.com/sosmed',
        ]);
        $res->assertStatus(201);

        $pengajuan = Pengajuan::find($res->json('data.id'));
        $this->assertEquals('Lomba Clean Name', $pengajuan->nama_lomba);
        $this->assertEquals('Tim Hore', $pengajuan->nama_tim);
        $this->assertStringNotContainsString('<script>', $pengajuan->nama_lomba);
    }

    public function test_health_check_and_seo_geo_endpoints(): void
    {
        $this->getJson('/api/health')
            ->assertStatus(200)
            ->assertJsonPath('status', 'healthy')
            ->assertJsonPath('services.database', 'connected');

        $this->get('/')->assertStatus(200)->assertSee('SIMPRESMA REST API Portal');
        $this->get('/llms.txt')->assertStatus(200)->assertSee('SIMPRESMA Backend REST API');
        $this->get('/robots.txt')->assertStatus(200)->assertSee('Sitemap:');
        $this->get('/sitemap.xml')->assertStatus(200)->assertSee('<urlset', false);
    }
}
