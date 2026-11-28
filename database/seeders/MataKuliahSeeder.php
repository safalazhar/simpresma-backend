<?php

namespace Database\Seeders;

use App\Models\MataKuliah;
use App\Models\Prodi;
use Illuminate\Database\Seeder;

class MataKuliahSeeder extends Seeder
{
    public function run(): void
    {
        $si = Prodi::where('singkatan', 'SI')->first();
        $ti = Prodi::where('singkatan', 'TI')->first();
        $if = Prodi::where('singkatan', 'IF')->first();

        $courses = [
            // Sistem Informasi
            [$si->id, 'KSI1401', 'Frontend Development', 3, 5],
            [$si->id, 'KSI1402', 'UI/UX Design', 3, 5],
            [$si->id, 'KSI1403', 'Pengembangan Aplikasi', 2, 5],
            [$si->id, 'KSI1404', 'Analisis dan Perancangan Sistem', 2, 4],
            [$si->id, 'KSI1405', 'Manajemen Proyek', 3, 6],
            [$si->id, 'KSI1406', 'Sistem Informasi Manajemen', 3, 4],
            [$si->id, 'MKI9007', 'Manajemen dan Kewirausahaan', 3, 6],
            [$si->id, 'KSI1408', 'Rekayasa Proses Bisnis', 3, 4],

            // Teknologi Informasi
            [$ti->id, 'KTU1053', 'Model Bisnis Digital', 3, 5],
            [$ti->id, 'KTU1055', 'Analisis Pasar dan Validasi Produk', 3, 5],
            [$ti->id, 'KTI1401', 'Frontend Development', 3, 5],
            [$ti->id, 'KTI1402', 'UI/UX Design', 3, 5],
            [$ti->id, 'KTI1403', 'Pengembangan Aplikasi', 2, 5],
            [$ti->id, 'KTI1404', 'Analisis dan Perancangan Sistem', 2, 4],
            [$ti->id, 'KTI1405', 'Manajemen Proyek', 3, 6],
            [$ti->id, 'KTI1406', 'Sistem Informasi Manajemen', 3, 4],

            // Informatika
            [$if->id, 'MKI9007', 'Manajemen dan Kewirausahaan', 3, 6],
            [$if->id, 'KIF1401', 'Frontend Development', 3, 5],
            [$if->id, 'KIF1402', 'UI/UX Design', 3, 5],
            [$if->id, 'KIF1403', 'Pengembangan Aplikasi', 2, 5],
            [$if->id, 'KIF1404', 'Analisis dan Perancangan Sistem', 2, 4],
            [$if->id, 'KIF1405', 'Manajemen Proyek', 3, 6],
            [$if->id, 'KIF1406', 'Sistem Informasi Manajemen', 3, 4],
        ];

        foreach ($courses as [$prodiId, $kode, $nama, $sks, $semester]) {
            MataKuliah::updateOrCreate(
                ['prodi_id' => $prodiId, 'kode_mk' => $kode],
                ['nama_mk' => $nama, 'sks' => $sks, 'semester' => $semester, 'is_active' => 1]
            );
        }
    }
}
