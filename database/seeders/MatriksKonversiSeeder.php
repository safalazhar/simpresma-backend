<?php

namespace Database\Seeders;

use App\Models\MatriksKonversi;
use App\Models\TahapanLomba;
use App\Models\TingkatanLomba;
use Illuminate\Database\Seeder;

class MatriksKonversiSeeder extends Seeder
{
    public function run(): void
    {
        $tingkatans = TingkatanLomba::orderBy('urutan')->pluck('id', 'urutan');
        $tahapans = TahapanLomba::orderBy('urutan')->pluck('id', 'urutan');

        $rows = [
            // 1: Internasional
            [1, 1, 2, 3, '2–3', 'AB'],
            [1, 2, 2, 3, '2–3', 'AB'],
            [1, 3, 4, 6, '4–6', 'A'],
            [1, 4, 8, 12, '8–12', 'A'],

            // 2: Nasional Kementerian (Gemastik, LIDM, Satria Data, NUDC, KDMI, MTQMN)
            [2, 1, null, null, '-', '-'],
            [2, 2, null, null, '-', '-'],
            [2, 3, 4, 6, '4–6', 'AB'],
            [2, 4, 6, 9, '6–9', 'A'],

            // 3: Nasional Kementerian (PKM, P2MW, PPK Ormawa, Pilmapres, Peksiminas)
            [3, 1, null, null, '-', '-'],
            [3, 2, 4, 6, '4–6', 'A'],
            [3, 3, 6, 9, '6–9', 'A'],
            [3, 4, 8, 12, '8–12', 'A'],

            // 4: Nasional Non Kementerian-Mandiri
            [4, 1, null, null, '-', '-'],
            [4, 2, null, null, '-', '-'],
            [4, 3, 2, 3, '2–3', 'AB'],
            [4, 4, 4, 6, '4–6', 'A'],

            // 5: Wilayah-Regional-Provinsi
            [5, 1, null, null, '-', '-'],
            [5, 2, null, null, '-', '-'],
            [5, 3, 2, 3, '2–3', 'B'],
            [5, 4, 4, 6, '4–6', 'AB'],

            // 6: Promahadesa
            [6, 1, null, null, '-', '-'],
            [6, 2, 2, 3, '2–3', 'A'],
            [6, 3, null, null, '-', '-'],
            [6, 4, null, null, '-', '-'],
        ];

        foreach ($rows as [$tUrutan, $thUrutan, $minSks, $maxSks, $rentang, $nilai]) {
            $tingkatanId = $tingkatans[$tUrutan] ?? null;
            $tahapanId = $tahapans[$thUrutan] ?? null;

            if (!$tingkatanId || !$tahapanId) {
                continue;
            }

            MatriksKonversi::updateOrCreate(
                ['tingkatan_id' => $tingkatanId, 'tahapan_id' => $tahapanId],
                [
                    'min_sks' => $minSks,
                    'max_sks' => $maxSks,
                    'rentang_sks' => $rentang,
                    'huruf_nilai' => $nilai,
                    'is_active' => 1,
                ]
            );
        }
    }
}
