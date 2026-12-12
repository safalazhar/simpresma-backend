# simbe — SIMPRESMA Backend (REST API)

Backend standalone **SIMPRESMA** berbasis **Laravel 12 + PHP 8.2** untuk sistem manajemen prestasi mahasiswa dan konversi SKS Fakultas Ilmu Komputer Universitas Jember. Dirancang selaras 100% dengan alur **5 Peran SRS** (`Mahasiswa`, `Verifikator`, `Tendik`, `Wadek`, dan `Kaprodi`).

---

## Ringkasan Peran & Alur SRS

1. **Mahasiswa**
   - Mengajukan prestasi lomba (upload PDF maks 10MB atau tautan URL anti-SSRF untuk Sertifikat, Poster, Surat Tugas Mahasiswa, Surat Tugas Dosen).
   - Merevisi dan mengirim ulang pengajuan yang berstatus `Ditolak` (`Perlu Perbaikan`).
   - Memilih mata kuliah konversi **setelah** pengajuan disetujui Verifikator (`Diterima`) sesuai pemetaan `Bidang`, `Prodi`, dan rentang SKS matriks.
   - Mengunduh SK Final PDF setelah diterbitkan oleh Tendik.
2. **Verifikator**
   - Mengakses dan memverifikasi pengajuan mahasiswa sesuai scope Program Studi (`Pending`, `Perlu Perbaikan`, `Riwayat`, `Data Prestasi`).
   - Menetapkan `Bidang` lomba saat menyetujui pengajuan (snapshot rentang SKS & huruf nilai diterapkan otomatis).
   - Mengelola **Master Data SKS** & **Master Data Nilai** (`/api/verifikator/matriks`).
3. **Tendik**
   - Melihat detail konversi secara **read-only** tanpa mengubah Bidang, SKS, Nilai, atau Mata Kuliah.
   - Mengunggah berkas **SK Final PDF** (`/api/tendik/pengajuan/{id}/upload-sk`) dan mengekspor laporan Excel.
4. **Wadek (Superadmin)**
   - Mengelola hak akses role `Verifikator`, `Tendik`, dan `Kaprodi` (`/api/wadek/accounts/*/roles`; role `Wadek` tidak menggunakan Switch Role).
   - Mengelola **Master Data Bidang** & **Pemetaan Mata Kuliah ke Bidang** (`/api/wadek/bidang`, `/api/wadek/bidang-mata-kuliah`).
   - Memantau data prestasi, rekap, konversi, performa Verifikator, Master SKS/Nilai (read-only), dan ekspor Excel lintas Prodi.
5. **Kaprodi**
   - Memantau dashboard, peninjauan prestasi (read-only), rekap, konversi, performa Verifikator (tanpa rasio persetujuan/penolakan individual), Master SKS/Nilai (read-only), dan ekspor Excel khusus **Program Studinya sendiri**.

---

## Cara Menjalankan Setelah Clone

```bash
# 1. Clone repository
git clone https://github.com/safalazhar/simpresma-backend.git
cd simpresma-backend

# 2. Install dependensi PHP
composer install

# 3. Salin environment & generate key
cp .env.example .env
php artisan key:generate

# 4. Siapkan database SQLite (default siap jalan)
# Windows PowerShell:
New-Item -ItemType File -Force database\database.sqlite
# Linux/macOS:
# touch database/database.sqlite

# (Opsional) Jika ingin memakai MySQL, ubah bagian DB_* di .env ke driver mysql.

# 5. Jalankan migrasi & seeder data demo (persis seperti simpresma-fe)
php artisan migrate:fresh --seed

# 6. Jalankan server API lokal
php artisan serve --host=127.0.0.1 --port=8000
```

Buka `http://127.0.0.1:8000` untuk mengakses **SIMPRESMA REST API Portal** beserta penguji endpoint interaktif untuk seluruh 5 peran.

### Reset Password

Permintaan reset password mengirim tautan ke email yang terdaftar. Secara default, mailer lokal menggunakan `log`, sehingga tautan reset dapat dilihat di `storage/logs/laravel.log` dan tidak dikirim ke inbox. Atur `MAIL_MAILER` beserta kredensial SMTP untuk pengiriman email sungguhan. `FRONTEND_URL` harus berisi alamat dasar frontend agar tautan email membuka halaman reset SIMPRESMA.

---

## Akun Demo & Mock Access (`/api/auth/mock-accounts` & `/api/auth/mock-login`)

Seluruh akun seeder menggunakan password `password`:

| Role | Email | Scope / Keterangan |
| :--- | :--- | :--- |
| **Mahasiswa** | `mahasiswa@fasilkom.unej.ac.id` | Chelsea Brilliant Syah Putra (`242410101079`, Sistem Informasi) |
| **Verifikator** | `verifikator.si@fasilkom.unej.ac.id`, `verifikator.ti@fasilkom.unej.ac.id`, `verifikator.if@fasilkom.unej.ac.id` | Dosen Verifikator (SI / TI / IF) |
| **Tendik** | `tendik@fasilkom.unej.ac.id` | Tendik FASILKOM |
| **Wadek** | `wadek@fasilkom.unej.ac.id` | Wakil Dekan FASILKOM (Superadmin) |
| **Kaprodi SI** | `kaprodi.si@fasilkom.unej.ac.id` | Kaprodi Sistem Informasi |
| **Kaprodi TI** | `kaprodi.ti@fasilkom.unej.ac.id` | Kaprodi Teknologi Informasi |
| **Kaprodi IF** | `kaprodi.if@fasilkom.unej.ac.id` | Kaprodi Informatika |

---

## Pengujian Otomatis

```bash
php artisan test
```

Seluruh 54 unit & feature test (400 assertions) terverifikasi lulus 100%. Lihat laporan audit lengkap di [docs/COMPREHENSIVE_BACKEND_AUDIT_REPORT.md](docs/COMPREHENSIVE_BACKEND_AUDIT_REPORT.md).
