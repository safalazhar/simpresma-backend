<?php

namespace Database\Seeders;

use App\Models\BidangLomba;
use App\Models\BidangMataKuliah;
use App\Models\MataKuliah;
use Illuminate\Database\Seeder;

class BidangMataKuliahSeeder extends Seeder
{
    public function run(): void
    {
        $mapping = [
            'Pembelajaran' => ['Pengembangan Aplikasi', 'Analisis dan Perancangan Sistem'],
            'Komputasi' => ['Frontend Development', 'Pengembangan Aplikasi'],
            'Seni' => ['UI/UX Design'],
            'Olahraga' => ['Manajemen Proyek'],
            'Penalaran' => ['Analisis dan Perancangan Sistem'],
            'Kewirausahaan' => ['Manajemen Proyek'],
            'Lainnya' => ['Sistem Informasi Manajemen'],
        ];

        foreach ($mapping as $bidangNama => $courseNames) {
            $bidang = BidangLomba::where('nama', $bidangNama)->first();
            if (!$bidang) {
                continue;
            }

            $courses = MataKuliah::whereIn('nama_mk', $courseNames)->get();
            foreach ($courses as $mk) {
                BidangMataKuliah::firstOrCreate(
                    ['bidang_id' => $bidang->id, 'mata_kuliah_id' => $mk->id],
                    ['is_active' => 1]
                );
            }
        }
    }
}
