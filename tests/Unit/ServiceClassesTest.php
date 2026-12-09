<?php

namespace Tests\Unit;

use App\Models\BidangLomba;
use App\Models\BidangMataKuliah;
use App\Models\User;
use App\Services\MatriksService;
use App\Services\PdfGeneratorService;
use App\Services\PengajuanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ServiceClassesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected MatriksService $matriksService;
    protected PengajuanService $pengajuanService;
    protected PdfGeneratorService $pdfService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->matriksService = app(MatriksService::class);
        $this->pengajuanService = app(PengajuanService::class);
        $this->pdfService = app(PdfGeneratorService::class);
    }

    public function test_matriks_service_snapshot_and_parse_range(): void
    {
        $m1 = $this->matriksService->snapshot(1, 2);
        $this->assertNotNull($m1);
        $this->assertEquals(2, $m1->min_sks);
        $this->assertEquals(3, $m1->max_sks);
        $this->assertEquals('AB', $m1->huruf_nilai);

        $parsed = $this->matriksService->parseSksRange('4–6');
        $this->assertEquals(['min_sks' => 4, 'max_sks' => 6, 'rentang_sks' => '4–6'], $parsed);

        $dash = $this->matriksService->parseSksRange('-');
        $this->assertNull($dash['min_sks']);
        $this->assertEquals('-', $dash['rentang_sks']);

        $byName = $this->matriksService->findByNames('Nasional Kementerian', 'Finalis');
        $this->assertNotNull($byName);
    }

    public function test_pdf_generator_service_produces_valid_pdf_header(): void
    {
        $bytes = $this->pdfService->generateDocumentPdf('TEST DOC', ['Line 1', 'Line 2']);
        $this->assertStringStartsWith('%PDF-1.4', $bytes);
        $this->assertStringEndsWith('%%EOF', $bytes);
    }

    public function test_pengajuan_service_submit_and_duplicate_rejection(): void
    {
        $mhs = User::where('email', 'mhs.si@fasilkom.unej.ac.id')->first();
        $bidang = BidangLomba::where('nama', 'Komputasi')->first();
        $mk = BidangMataKuliah::where('bidang_id', $bidang->id)
            ->whereHas('mataKuliah', fn ($q) => $q->where('prodi_id', $mhs->prodi_id))
            ->with('mataKuliah')->first()->mataKuliah;

        $data = [
            'nama_tim' => 'Tim Robotik SI',
            'no_whatsapp' => '08123456789',
            'nama_lomba' => 'Lomba Coding Nasional 2026',
            'bidang_id' => $bidang->id,
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'mata_kuliah_ids' => [$mk->id],
            'link_sertifikat' => 'https://drive.google.com/file/sertifikat.pdf',
            'link_poster' => 'https://drive.google.com/file/poster.pdf',
            'link_sosmed' => 'https://instagram.com/p/example',
        ];

        $pengajuan = $this->pengajuanService->submit($data, $mhs);

        $this->assertDatabaseHas('pengajuan', [
            'id' => $pengajuan->id,
            'user_id' => $mhs->id,
            'status' => 'pending',
            'snapshot_huruf_nilai' => 'AB',
        ]);

        $this->expectException(ValidationException::class);
        $this->pengajuanService->submit($data, $mhs);
    }

    public function test_pengajuan_service_rejects_wrong_prodi_or_out_of_range_sks(): void
    {
        $mhs = User::where('email', 'mhs.si@fasilkom.unej.ac.id')->first();
        $bidang = BidangLomba::where('nama', 'Komputasi')->first();
        $mkTI = BidangMataKuliah::where('bidang_id', $bidang->id)
            ->whereHas('mataKuliah', fn ($q) => $q->where('prodi_id', 2))
            ->with('mataKuliah')->first()->mataKuliah;

        $this->expectException(ValidationException::class);
        $this->pengajuanService->submit([
            'no_whatsapp' => '08123456789',
            'nama_lomba' => 'Lomba Wrong Prodi MK',
            'bidang_id' => $bidang->id,
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'mata_kuliah_ids' => [$mkTI->id],
            'link_sertifikat' => 'https://example.com/sertifikat.pdf',
        ], $mhs);
    }

    public function test_full_workflow_verifikasi_pilih_matkul_dan_upload_sk(): void
    {
        $mhs = User::where('email', 'mhs.si@fasilkom.unej.ac.id')->first();
        $verifSI = User::where('email', 'verifikator.si@fasilkom.unej.ac.id')->first();
        $verifTI = User::where('email', 'verifikator.ti@fasilkom.unej.ac.id')->first();
        $tendik = User::where('email', 'tendik@fasilkom.unej.ac.id')->first();

        $pengajuan = $this->pengajuanService->submit([
            'no_whatsapp' => '08123456789',
            'nama_lomba' => 'Workflow Test Lomba',
            'tingkatan_id' => 1,
            'tahapan_id' => 2,
            'link_sertifikat' => 'https://example.com/sertifikat.pdf',
            'link_poster' => 'https://example.com/poster.pdf',
            'link_sosmed' => 'https://instagram.com/p/workflow',
        ], $mhs);

        try {
            $this->pengajuanService->terima($pengajuan, $verifTI, ['bidang' => 'Komputasi']);
            $this->fail('Verifikator TI must not approve SI submission');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertEquals(403, $e->getStatusCode());
        }

        $diterima = $this->pengajuanService->terima($pengajuan, $verifSI, ['bidang' => 'Komputasi']);
        $this->assertEquals('diterima', $diterima->status);
        $this->assertEquals('Komputasi', $diterima->bidang->nama);

        $terkonversi = $this->pengajuanService->pilihMataKuliah($diterima, $mhs, ['Frontend Development']);
        $this->assertEquals('terkonversi', $terkonversi->status);

        $skUploaded = $this->pengajuanService->uploadSk($terkonversi, $tendik, [
            'sk_file_name' => 'SK_Workflow_Test.pdf',
        ]);
        $this->assertTrue($skUploaded->sk_uploaded);
        $this->assertEquals('SK_Workflow_Test.pdf', $skUploaded->sk_file_name);
    }
}
