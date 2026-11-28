<?php

namespace Database\Seeders;

use App\Models\BidangLomba;
use Illuminate\Database\Seeder;

class BidangLombaSeeder extends Seeder
{
    public function run(): void
    {
        $bidangList = [
            ['nama' => 'Pembelajaran', 'keterangan' => 'Bidang lomba pembelajaran dan inovasi pendidikan'],
            ['nama' => 'Komputasi', 'keterangan' => 'Bidang lomba pemrograman, AI, keamanan siber, dan pengembangan perangkat lunak'],
            ['nama' => 'Seni', 'keterangan' => 'Bidang lomba desain UI/UX, grafis, multimedia, dan seni'],
            ['nama' => 'Olahraga', 'keterangan' => 'Bidang lomba olahraga dan prestasi non-akademik'],
            ['nama' => 'Penalaran', 'keterangan' => 'Bidang lomba karya tulis ilmiah, debat, dan penalaran'],
            ['nama' => 'Kewirausahaan', 'keterangan' => 'Bidang lomba bisnis digital dan kewirausahaan mahasiswa'],
            ['nama' => 'Lainnya', 'keterangan' => 'Bidang lomba umum lainnya'],
        ];

        foreach ($bidangList as $item) {
            BidangLomba::firstOrCreate(
                ['nama' => $item['nama']],
                ['keterangan' => $item['keterangan'], 'is_active' => 1]
            );
        }
    }
}
