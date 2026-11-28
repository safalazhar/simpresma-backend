<?php

namespace App\Services;

use App\Models\MatriksKonversi;
use App\Models\TahapanLomba;
use App\Models\TingkatanLomba;

class MatriksService
{
    public function snapshot(int $tingkatanId, int $tahapanId): ?MatriksKonversi
    {
        return MatriksKonversi::where('tingkatan_id', $tingkatanId)
            ->where('tahapan_id', $tahapanId)
            ->where('is_active', true)
            ->first();
    }

    public function findByNames(string $tingkatanName, string $tahapanName): ?MatriksKonversi
    {
        $tingkatan = TingkatanLomba::all()->first(function (TingkatanLomba $row) use ($tingkatanName) {
            if ($row->nama === $tingkatanName) {
                return true;
            }
            if ($row->nama === 'Nasional Kementerian' && str_starts_with($tingkatanName, 'Nasional Kementerian')) {
                return true;
            }
            if ($tingkatanName === 'Nasional Kementerian' && str_starts_with($row->nama, 'Nasional Kementerian')) {
                return true;
            }

            return false;
        });

        $tahapan = TahapanLomba::where('nama', $tahapanName)->first();
        if (!$tingkatan || !$tahapan) {
            return null;
        }

        return $this->snapshot($tingkatan->id, $tahapan->id);
    }

    public function parseSksRange(?string $rentang): array
    {
        $clean = trim((string) $rentang);
        if ($clean === '' || $clean === '-') {
            return [
                'min_sks' => null,
                'max_sks' => null,
                'rentang_sks' => '-',
            ];
        }

        preg_match_all('/\d+/', $clean, $matches);
        $numbers = array_map('intval', $matches[0] ?? []);

        if (empty($numbers)) {
            return [
                'min_sks' => null,
                'max_sks' => null,
                'rentang_sks' => '-',
            ];
        }

        $min = $numbers[0];
        $max = $numbers[1] ?? $numbers[0];

        if ($max < $min) {
            [$min, $max] = [$max, $min];
        }

        $formatted = $min === $max ? (string) $min : "{$min}–{$max}";

        return [
            'min_sks' => $min,
            'max_sks' => $max,
            'rentang_sks' => $formatted,
        ];
    }
}
