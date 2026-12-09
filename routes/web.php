<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/login', function () {
    return response()->json([
        'success' => false,
        'status' => 'error',
        'message' => 'Sesi login telah berakhir atau tidak valid. Silakan login kembali.',
    ], 401);
})->name('login');

Route::get('/robots.txt', function () {
    $baseUrl = rtrim(url('/'), '/');
    $content = implode("\n", [
        'User-agent: *',
        'Allow: /',
        'Disallow: /api/admin/',
        "Sitemap: {$baseUrl}/sitemap.xml",
    ]);

    return response($content, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
});

Route::get('/llms.txt', function () {
    $content = implode("\n", [
        '# SIMPRESMA Backend REST API',
        '',
        '> Sistem Informasi Manajemen Prestasi Mahasiswa — Fakultas Ilmu Komputer, Universitas Jember',
        '',
        '## Roles & Access Scopes',
        '- Mahasiswa: Submit prestasi, revisi pengajuan ditolak, pilih mata kuliah setelah disetujui, unduh SK final PDF.',
        '- Verifikator: Verifikasi pengajuan sesuai Prodi scope, tetapkan Bidang Lomba saat menyetujui, kelola Master Data SKS dan Nilai.',
        '- Tendik: Lihat hasil konversi secara read-only dan unggah SK Final PDF.',
        '- Wadek (Superadmin): Kelola hak akses Verifikator/Tendik/Kaprodi, kelola Master Data Bidang dan pemetaan Mata Kuliah, pantau lintas Prodi, ekspor Excel.',
        '- Kaprodi: Pantau dashboard, pengajuan, rekap, konversi, performa Verifikator, dan ekspor Excel khusus Prodi sendiri.',
        '',
        '## Key Endpoints',
        '- GET /api/health',
        '- POST /api/auth/login',
        '- GET /api/auth/mock-accounts',
        '- POST /api/auth/mock-login',
        '- POST /api/auth/switch-role',
        '- GET /api/auth/me',
        '- PUT /api/auth/profile',
        '- GET /api/ref/prodi | /api/ref/tingkatan | /api/ref/tahapan | /api/ref/bidang | /api/ref/matriks | /api/ref/mata-kuliah | /api/ref/bidang-mapping',
        '- GET /api/pengajuan/{id}/dokumen/{type}',
        '- /api/mahasiswa/* | /api/verifikator/* | /api/tendik/* | /api/wadek/* | /api/kaprodi/*',
    ]);

    return response($content, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
});

Route::get('/sitemap.xml', function () {
    $baseUrl = rtrim(url('/'), '/');
    $date = now()->toDateString();
    $xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc>{$baseUrl}/</loc>
    <lastmod>{$date}</lastmod>
    <changefreq>weekly</changefreq>
    <priority>1.0</priority>
  </url>
  <url>
    <loc>{$baseUrl}/api/health</loc>
    <lastmod>{$date}</lastmod>
    <changefreq>daily</changefreq>
    <priority>0.8</priority>
  </url>
</urlset>
XML;

    return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
});
