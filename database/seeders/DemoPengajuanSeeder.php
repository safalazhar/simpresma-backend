<?php

namespace Database\Seeders;

use App\Models\BidangLomba;
use App\Models\MataKuliah;
use App\Models\MatriksKonversi;
use App\Models\Pengajuan;
use App\Models\PengajuanHistory;
use App\Models\PengajuanMataKuliah;
use App\Models\TahapanLomba;
use App\Models\TingkatanLomba;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoPengajuanSeeder extends Seeder
{
    public function run(): void
    {
        if (Pengajuan::exists()) {
            return;
        }

        $users = User::all()->keyBy('email');
        $bidangs = BidangLomba::pluck('id', 'nama');
        $tingkatans = TingkatanLomba::orderBy('urutan')->pluck('id', 'urutan');
        $tahapans = TahapanLomba::orderBy('urutan')->pluck('id', 'urutan');

        $verif = $users['verif.si@test.com'] ?? $users['verifikator@fasilkom.unej.ac.id'];
        $tendik = $users['tendik@fasilkom.unej.ac.id'] ?? $users['tendik@test.com'];

        $seedItems = [
            [
                'email' => 'mahasiswa@fasilkom.unej.ac.id',
                'lomba' => 'Gemastik',
                'bidang' => 'Komputasi',
                'tingkatan_urutan' => 2,
                'tahapan_urutan' => 4,
                'jenis' => 'Individu',
                'status' => 'pending',
                'tanggal' => '2026-08-10 09:00:00',
            ],
            [
                'email' => 'andi.setiawan@fasilkom.unej.ac.id',
                'lomba' => 'Program Kreativitas Mahasiswa',
                'bidang' => 'Pembelajaran',
                'tingkatan_urutan' => 3,
                'tahapan_urutan' => 2,
                'jenis' => 'Kelompok',
                'nama_tim' => 'Tim PKM TI',
                'status' => 'diterima',
                'matkul' => ['Pengembangan Aplikasi', 'Manajemen Proyek'],
                'sks_range' => '4–6',
                'nilai' => 'A',
                'tanggal' => '2026-08-08 10:00:00',
            ],
            [
                'email' => 'rina.wulandari@fasilkom.unej.ac.id',
                'lomba' => 'Kompetisi Inovasi Mahasiswa',
                'bidang' => 'Kewirausahaan',
                'tingkatan_urutan' => 5,
                'tahapan_urutan' => 4,
                'jenis' => 'Kelompok',
                'nama_tim' => 'Tim Inovasi IF',
                'status' => 'ditolak',
                'feedback' => 'Dokumen pendukung yang diunggah belum sesuai dengan ketentuan.',
                'tanggal' => '2026-08-05 11:00:00',
            ],
            [
                'email' => 'budi.pratama@fasilkom.unej.ac.id',
                'lomba' => 'UI/UX Design Competition',
                'bidang' => 'Seni',
                'tingkatan_urutan' => 4,
                'tahapan_urutan' => 3,
                'jenis' => 'Individu',
                'status' => 'terkonversi',
                'matkul' => ['UI/UX Design'],
                'sks_range' => '4–6',
                'nilai' => 'A',
                'tanggal' => '2026-08-01 14:00:00',
            ],
            [
                'email' => 'siti.aulia@fasilkom.unej.ac.id',
                'lomba' => 'Gemastik XVI - Pengembangan Perangkat Lunak',
                'bidang' => null,
                'tingkatan_urutan' => 2,
                'tahapan_urutan' => 4,
                'jenis' => 'Kelompok',
                'nama_tim' => 'Siti & Team',
                'status' => 'pending',
                'st_mhs' => true,
                'st_dsn' => true,
                'tanggal' => '2026-09-29 09:00:00',
            ],
            [
                'email' => 'fajar.ramadhan@fasilkom.unej.ac.id',
                'lomba' => 'Kompetisi Inovasi Teknologi Mahasiswa',
                'bidang' => null,
                'tingkatan_urutan' => 5,
                'tahapan_urutan' => 3,
                'jenis' => 'Individu',
                'status' => 'pending',
                'tanggal' => '2026-09-29 10:00:00',
            ],
            [
                'email' => 'nabila.putri@fasilkom.unej.ac.id',
                'lomba' => 'Kompetisi UI/UX Digital Nasional',
                'bidang' => null,
                'tingkatan_urutan' => 4,
                'tahapan_urutan' => 4,
                'jenis' => 'Individu',
                'status' => 'pending',
                'tanggal' => '2026-09-29 11:00:00',
            ],
            [
                'email' => 'mahasiswa@fasilkom.unej.ac.id',
                'lomba' => 'UI/UX Design Competition Nasional',
                'bidang' => 'Seni',
                'tingkatan_urutan' => 4,
                'tahapan_urutan' => 2,
                'jenis' => 'Individu',
                'status' => 'pending',
                'tanggal' => '2026-10-01 09:00:00',
            ],
            [
                'email' => 'mahasiswa@fasilkom.unej.ac.id',
                'lomba' => 'Kompetisi Inovasi Mahasiswa Wilayah',
                'bidang' => 'Kewirausahaan',
                'tingkatan_urutan' => 5,
                'tahapan_urutan' => 3,
                'jenis' => 'Individu',
                'status' => 'pending',
                'tanggal' => '2026-09-30 09:00:00',
            ],
            [
                'email' => 'mahasiswa@fasilkom.unej.ac.id',
                'lomba' => 'PKM-KC 2026 — Kewirausahaan Cerdas',
                'bidang' => 'Pembelajaran',
                'tingkatan_urutan' => 3,
                'tahapan_urutan' => 4,
                'jenis' => 'Individu',
                'status' => 'diterima',
                'sks_range' => '4–6',
                'min_sks' => 4,
                'max_sks' => 6,
                'nilai' => 'A',
                'tanggal' => '2026-09-02 10:00:00',
            ],
            [
                'email' => 'mahasiswa@fasilkom.unej.ac.id',
                'lomba' => 'Lomba UI/UX Nasional',
                'bidang' => 'Komputasi',
                'tingkatan_urutan' => 4,
                'tahapan_urutan' => 4,
                'jenis' => 'Individu',
                'status' => 'diterima',
                'sks_range' => '4–6',
                'min_sks' => 4,
                'max_sks' => 6,
                'nilai' => 'A',
                'tanggal' => '2026-08-20 10:00:00',
            ],
            [
                'email' => 'mahasiswa@fasilkom.unej.ac.id',
                'lomba' => 'Gemastik XVII — Pengembangan Perangkat Lunak',
                'bidang' => 'Komputasi',
                'tingkatan_urutan' => 2,
                'tahapan_urutan' => 3,
                'jenis' => 'Kelompok',
                'nama_tim' => 'Garuda Dev',
                'status' => 'terkonversi',
                'matkul' => ['Frontend Development', 'Pengembangan Aplikasi'],
                'sks_range' => '4–6',
                'nilai' => 'AB',
                'sk_uploaded' => true,
                'sk_file_name' => 'SK_Konversi_Gemastik_XVII.pdf',
                'st_mhs' => true,
                'st_dsn' => true,
                'tanggal' => '2026-09-28 13:00:00',
            ],
            [
                'email' => 'mahasiswa@fasilkom.unej.ac.id',
                'lomba' => 'Lomba Karya Tulis Ilmiah Jawa Timur',
                'bidang' => 'Penalaran',
                'tingkatan_urutan' => 5,
                'tahapan_urutan' => 4,
                'jenis' => 'Individu',
                'status' => 'ditolak',
                'feedback' => 'Dokumen pendukung yang diunggah belum sesuai dengan ketentuan.',
                'tanggal' => '2026-09-14 14:00:00',
            ],
        ];

        foreach ($seedItems as $item) {
            $user = $users[$item['email']] ?? null;
            if (!$user) {
                continue;
            }

            $tingkatanId = $tingkatans[$item['tingkatan_urutan']];
            $tahapanId = $tahapans[$item['tahapan_urutan']];
            $matriks = MatriksKonversi::where('tingkatan_id', $tingkatanId)->where('tahapan_id', $tahapanId)->first();

            $status = $item['status'];
            $isVerified = in_array($status, ['diterima', 'ditolak', 'terkonversi', 'selesai'], true);

            $pengajuan = Pengajuan::create([
                'user_id' => $user->id,
                'prodi_id' => $user->prodi_id,
                'nama_tim' => $item['nama_tim'] ?? null,
                'jenis' => $item['jenis'],
                'no_whatsapp' => $user->no_whatsapp ?: '081234567890',
                'nama_lomba' => $item['lomba'],
                'bidang_id' => $item['bidang'] ? ($bidangs[$item['bidang']] ?? null) : null,
                'tingkatan_id' => $tingkatanId,
                'tahapan_id' => $tahapanId,
                'snapshot_min_sks' => $item['min_sks'] ?? $matriks?->min_sks,
                'snapshot_max_sks' => $item['max_sks'] ?? $matriks?->max_sks,
                'snapshot_rentang_sks' => $item['sks_range'] ?? ($matriks?->sks_display ?? '-'),
                'snapshot_huruf_nilai' => $item['nilai'] ?? $matriks?->huruf_nilai,
                'link_sertifikat' => 'https://simpresma.unej.ac.id/demo/Sertifikat_Bukti_Tahapan.pdf',
                'status_surat_tugas_mahasiswa' => $item['st_mhs'] ?? false,
                'link_surat_tugas_mahasiswa' => ($item['st_mhs'] ?? false) ? 'https://simpresma.unej.ac.id/demo/Surat_Tugas_Mahasiswa.pdf' : null,
                'status_surat_tugas_dosen' => $item['st_dsn'] ?? false,
                'link_surat_tugas_dosen' => ($item['st_dsn'] ?? false) ? 'https://simpresma.unej.ac.id/demo/Surat_Tugas_Dosen_Pembimbing.pdf' : null,
                'link_poster' => 'https://simpresma.unej.ac.id/demo/Poster_Lomba.pdf',
                'link_sosmed' => 'https://instagram.com/fasilkom.unej',
                'status' => $status,
                'feedback_verifikator' => $item['feedback'] ?? ($status === 'diterima' ? 'Pengajuan disetujui untuk pemilihan mata kuliah.' : null),
                'verifikator_id' => $isVerified ? $verif?->id : null,
                'verified_at' => $isVerified ? now()->subDays(2) : null,
                'sk_uploaded' => $item['sk_uploaded'] ?? false,
                'sk_file_name' => $item['sk_file_name'] ?? null,
                'tendik_id' => ($item['sk_uploaded'] ?? false) ? $tendik?->id : null,
                'processed_at' => ($item['sk_uploaded'] ?? false) ? now()->subDay() : null,
                'created_at' => $item['tanggal'],
                'updated_at' => $item['tanggal'],
            ]);

            if (!empty($item['matkul'])) {
                $courses = MataKuliah::where('prodi_id', $user->prodi_id)
                    ->whereIn('nama_mk', $item['matkul'])
                    ->get();

                foreach ($courses as $mk) {
                    PengajuanMataKuliah::create([
                        'pengajuan_id' => $pengajuan->id,
                        'mata_kuliah_id' => $mk->id,
                        'sks_snapshot' => $mk->sks,
                        'huruf_nilai' => $item['nilai'] ?? $matriks?->huruf_nilai,
                    ]);
                }
            }

            PengajuanHistory::create([
                'pengajuan_id' => $pengajuan->id,
                'status' => 'pending',
                'feedback' => null,
                'changed_by' => $user->id,
                'created_at' => $item['tanggal'],
            ]);

            if ($status !== 'pending') {
                PengajuanHistory::create([
                    'pengajuan_id' => $pengajuan->id,
                    'status' => $status,
                    'feedback' => $item['feedback'] ?? null,
                    'changed_by' => $verif?->id,
                    'created_at' => now()->subDay(),
                ]);
            }
        }
    }
}
