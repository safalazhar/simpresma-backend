# Laporan Audit & Implementasi Backend SIMPRESMA

**Workspace:** `C:\Users\user\Downloads\simpresma-be`  
**Referensi Alur Frontend:** `C:\Users\user\Downloads\simpresma-fe.zip` (Laravel 12 + React 19 shell)  
**Referensi Pemisahan Proyek:** `D:\iann kuliah\project\simpresma\simpresma-backend`  
**Tanggal Audit:** 19 November 2026

---

## Konfirmasi Struktur `simpresma-fe`

Benar, `C:\Users\user\Downloads\simpresma-fe.zip` (maupun `simpresma-sprint-2v6`) mencampur Laravel 12 dan React 19 + TailAdmin dalam satu proyek, di mana sisi Laravel hanya berisi kerangka kosong (`app/Models/User.php`, `routes/web.php` catch-all SPA, tanpa tabel/controller/API SIMPRESMA) sementara seluruh logika 5 peran SRS disimpan secara mock di React + `localStorage` (`resources/js/react/pages/Simpresma/`).

Backend standalone pada `C:\Users\user\Downloads\simpresma-be` dibangun terpisah sepenuhnya (tanpa menyentuh `simpresma-fe`) dengan mempertahankan 100% alur inti 5 peran SRS sekaligus memperbaiki alur yang miss atau masih berupa mock.

---

## 1. Matriks Checklist Audit (PASS / WARNING / FAIL / N/A)

| Kategori | Cakupan & Skill | Status | Keterangan Terverifikasi |
| :--- | :--- | :---: | :--- |
| **1. Keamanan & Arsitektur Kode** | `/code-auditor`, `/audit` (OWASP ASVS 4.0) | **PASS** | Sanctum Bearer Auth, RBAC 5 peran + `admin`, proteksi IDOR per kepemilikan & scope Prodi (`VerifikatorProdi`, `KaprodiController`), sanitasi XSS (`strip_tags`), anti-SSRF (`SafeUrl`), `DB::transaction`, `SecurityHeadersMiddleware`, dan rate limiter (`login`, `submissions`, `api`, `telegram-webhook`). |
| **2. Tipe Data, Linter & Unit Test** | `/code-quality-check` | **PASS** | Tidak ada codebase TypeScript di repo backend murni (`tsconfig.json` tidak ada); seluruh logika bisnis PHP 8.2 / Laravel 12 diverifikasi dengan **54 unit & feature test PHPUnit (400 assertions) lulus 100% dalam 2,19s**. |
| **3. Performa Framework React / Next.js** | `/vercel-react-best-practices`, `/vercel-optimize`, `/vercel-composition-patterns` | **N/A** | Dilewati sesuai instruksi karena `simpresma-be` adalah backend REST API murni (non-React). |
| **4. Standar UI/UX, Aksesibilitas & Mobile** | `/web-design-guidelines`, `/antislop-human`, `/antislop-layoutmobile` | **PASS** | Portal REST API (`welcome.blade.php`) menggunakan semantic landmarks (`header`, `main`, `section`, `footer`, `h1 -> h2`), rasio kontras tinggi solid (`#0F172A` / `#FFFFFF`), fokus keyboard terlihat (`:focus-visible`), tap target tombol & tautan footer `>= 44px`, dan `0` horizontal overflow pada viewport mobile `375x812`. |
| **5. Desain Orisinil & Anti-Slop** | `/design-md`, `/design-taste-frontend`, `/no-ai-slop`, `/antislop-ui`, `/antislop-copywriting`, `/antislop-code` | **PASS** | **0 CSS gradient** (`linear-gradient`, `radial-gradient`, `conic-gradient`) pada seluruh CSS/HTML (`welcome.blade.php`), copywriting formal akademik, dan komentar kode bersih tanpa banner dekoratif atau emoji. |
| **6. SEO, Social Preview & AI Search (GEO)** | `/seo-technical`, `/seo-schema`, `/seo-geo`, `/seo-social-preview`, `/seo-sitemap` | **PASS** | Portal menyertakan `<title>`, `<meta name="description">`, `canonical`, Open Graph (`og:*`), Twitter Card (`twitter:*`), JSON-LD Schema.org `WebAPI`, serta endpoint dinamis `/llms.txt`, `/robots.txt`, dan `/sitemap.xml` (`HTTP 200`). |
| **7. Benchmark Lighthouse & CWV CLI** | `/unlighthouse`, `/lighthouse-ci`, `/seomator` | **WARNING** | Paket Node `@lhci/cli`, `unlighthouse`, dan `seomator` tidak terpasang di backend PHP ini; verifikasi dilakukan langsung melalui browser DevTools (`0` console errors, `0` failed network requests across 14 requests, `17.774 bytes` HTML payload). |
| **8. Testing Perangkat Mobile Android** | `/artemis` | **N/A** | Dilewati sesuai instruksi karena proyek ini bukan aplikasi mobile Android/Flutter/React Native. |

---

## 2. Daftar Rekomendasi Tindakan & Perbaikan (Prioritas P0 → P3)

| Prioritas | ID | Temuan / Gap dari `simpresma-fe` | Tindakan Perbaikan | Status |
| :---: | :---: | :--- | :--- | :---: |
| **P0** | BE-01 | `simpresma-fe` tidak memiliki backend database/API (semua data di `localStorage`) | Membangun backend standalone Laravel 12 lengkap (SQLite default + konfigurasi MySQL siap pakai) beserta seeder 13 data demo & akun dari `simpresma-fe`. | **Fixed & Verified** |
| **P0** | BE-02 | Bug Blade `ParseError` pada `welcome.blade.php` karena `@context` di JSON-LD dikompilasi sebagai directive Blade Laravel 12 (menyebabkan HTTP 500 saat diakses) | Mengganti blok JSON-LD menjadi `{!! json_encode([...], JSON_UNESCAPED_SLASHES \| JSON_PRETTY_PRINT) !!}` dan membersihkan view cache. | **Fixed & Verified** |
| **P0** | BE-03 | Alur revisi/resubmit untuk pengajuan berstatus `Ditolak` (`Perlu Perbaikan`) belum tersedia | Menambahkan `POST/PUT /api/mahasiswa/pengajuan/{id}/revisi` (`PengajuanService::revisi`) untuk memperbaiki data/dokumen dan mereset status ke `pending`. | **Fixed & Verified** |
| **P0** | BE-04 | Konflik validasi `StorePengajuanRequest`: `required_if` pada `link_surat_tugas_*` menolak upload file PDF (`file_surat_tugas_*`) tanpa link URL | Mengubah aturan `link_surat_tugas_*` menjadi `nullable` dan menyerahkan pengecekan wajib (file PDF **atau** URL) pada `withValidator()`. | **Fixed & Verified** |
| **P1** | BE-05 | Peran ke-5 **Kaprodi** belum ada di backend lama, serta kewenangan Master Data terbalik (Wadek mengelola SKS/Nilai, padahal di `simpresma-fe` dikelola Verifikator) | Menambahkan `KaprodiController` (terisolasi ketat pada `prodi_id` sendiri), memindahkan CRUD Matriks SKS/Nilai ke `Verifikator\MatriksController`, dan menjadikan `/api/wadek/matriks` read-only. | **Fixed & Verified** |
| **P1** | BE-06 | Pemilihan Mata Kuliah pada `simpresma-fe` terjadi **setelah** Verifikator menyetujui (`Diterima`) dan menetapkan `Bidang`, bukan saat awal submit | Membuat `bidang_id` opsional saat submit awal, wajib diisi saat Verifikator `terima`, dan menambahkan `POST /api/mahasiswa/pengajuan/{id}/pilih-matkul` dengan validasi Prodi + Bidang + rentang SKS. | **Fixed & Verified** |
| **P1** | BE-07 | `Wadek\VerifikatorController` lama hanya menyinkronkan pivot `user_roles` tanpa memperbarui kolom JSON `users.role` | Memperbaiki sinkronisasi agar memakai `User::assignRole()` dan `User::revokeRole()` serta menambahkan `Wadek\AccessManagementController`. | **Fixed & Verified** |
| **P2** | BE-08 | `VerifikatorProfil` kosong pada `simpresma-fe` dan belum ada API `mock-access`, `switch-role`, serta stream PDF asli/simulasi | Menambahkan `GET /api/auth/mock-accounts`, `POST /api/auth/mock-login`, `POST /api/auth/switch-role` (diblokir untuk `Wadek`), `PUT /api/auth/profile`, upload PDF 10MB, dan `DokumenController` (`PdfGeneratorService`). | **Fixed & Verified** |
| **P3** | BE-09 | Tautan footer pada portal HTML memiliki tinggi klik `< 44px` (`17.6px`) | Menambahkan `.site-footer a { display: inline-flex; align-items: center; min-height: 44px; padding: 0 8px; }`. | **Fixed & Verified** |

---

## 3. Kode Perbaikan Langsung (Drop-in Highlights)

### A. Perbaikan JSON-LD Blade `@context` (`resources/views/welcome.blade.php`)
```blade
<script type="application/ld+json">
{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'WebAPI',
    'name' => 'SIMPRESMA Backend REST API',
    'description' => 'REST API untuk sistem manajemen prestasi mahasiswa dan konversi SKS Fakultas Ilmu Komputer Universitas Jember.',
    'url' => url('/'),
    'documentation' => url('/llms.txt'),
    'provider' => [
        '@type' => 'CollegeOrUniversity',
        'name' => 'Fakultas Ilmu Komputer, Universitas Jember',
    ],
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
</script>
```

### B. Perbaikan Validasi File Upload PDF + Link Fallback (`app/Http/Requests/Mahasiswa/StorePengajuanRequest.php`)
```php
'status_surat_tugas_mahasiswa' => ['nullable', 'boolean'],
'file_surat_tugas_mahasiswa' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
'link_surat_tugas_mahasiswa' => ['nullable', 'url', 'max:500', new SafeUrl()],

'status_surat_tugas_dosen' => ['nullable', 'boolean'],
'file_surat_tugas_dosen' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
'link_surat_tugas_dosen' => ['nullable', 'url', 'max:500', new SafeUrl()],
```
*(Dilengkapi pengecekan `withValidator` untuk memastikan jika status = Ya, maka minimal salah satu dari PDF upload atau tautan URL tersedia.)*

### C. Isolasi Ketat Prodi Kaprodi & Larangan Switch Role Wadek
- `app/Http/Controllers/Kaprodi/KaprodiController.php`: menolak permintaan lintas prodi (`?prodi=TI` atau `/api/kaprodi/monitoring/{id}` prodi lain) dengan HTTP `403`.
- `app/Http/Controllers/Auth/AuthController.php`: `switchRole()` menolak user dengan role `wadek` (HTTP `403`).

---

## 4. Screenshots & Verifikasi Visual (Sebelum vs Sesudah)

1. **Sebelum Perbaikan (HTTP 500 ParseError Blade `@context`):** `docs/audit-screenshots/01-before-fix-blade-500.png`
2. **Sesudah Perbaikan — Desktop (`1440x900`, Zero Gradient, Interactive 5-Role API Tester HTTP 200):** `docs/audit-screenshots/02-after-fix-desktop-1440x900.png`
3. **Sesudah Perbaikan — Mobile (`375x812`, Zero Horizontal Overflow):** `docs/audit-screenshots/03-after-fix-mobile-375x812.png`

---

## 5. Ringkasan Pengujian & Audit Performa

- **Migrasi & Seeder (`php artisan migrate:fresh --seed --force`):** Selesai bersih tanpa error (`RoleSeeder`, `ProdiSeeder`, `TingkatanLombaSeeder`, `TahapanLombaSeeder`, `BidangLombaSeeder`, `MataKuliahSeeder`, `BidangMataKuliahSeeder`, `MatriksKonversiSeeder`, `DummyUserSeeder`, `DemoPengajuanSeeder` berisi 13 record persis seperti `simpresma-fe`).
- **PHPUnit (`php artisan test` setelah edit terakhir):** **54 passed (400 assertions), 0 failed, 0 skipped, durasi 2.19s**.
- **Browser DevTools (`http://127.0.0.1:8001/`):**
  - Console errors: **0**
  - Failed network requests: **0** (seluruh 14 request awal & 7 tombol penguji 5 role mengembalikan `HTTP 200`)
  - CSS gradients: **0**
  - Mobile overflow (`375x812`): **0** (`width = 360px` pada `html`, `body`, `header`, `main`, `footer`; tabel dibungkus `.table-wrap`)
  - Ukuran HTML portal: `17.774 bytes` (`< 2 MB`)
