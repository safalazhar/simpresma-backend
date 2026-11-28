<?php

namespace App\Exports;

use App\Models\Pengajuan;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PengajuanExport implements
    FromCollection,
    WithHeadings,
    WithMapping,
    ShouldAutoSize,
    WithStyles,
    WithTitle
{
    protected Collection $data;

    public function __construct(Collection $data)
    {
        $this->data = $data;
    }

    public function collection(): Collection
    {
        return $this->data;
    }

    public function title(): string
    {
        return 'Laporan Prestasi Mahasiswa';
    }

    public function headings(): array
    {
        return [
            'No',
            'NIM',
            'Nama Mahasiswa',
            'Program Studi',
            'Nama Lomba',
            'Bidang Lomba',
            'Tingkatan',
            'Tahapan / Capaian',
            'Tanggal Pengajuan',
            'Status',
            'SKS Dikonversi',
            'Mata Kuliah',
            'Nilai Akhir',
            'Link Sertifikat',
            'Berkas / Link SK',
            'Verifikator',
            'Tanggal Verifikasi',
        ];
    }

    public function map($row): array
    {
        static $no = 0;
        $no++;

        /** @var Pengajuan $row */
        $mataKuliahs = $row->pengajuanMataKuliahs ?? collect();
        $mkNames = $mataKuliahs->map(fn ($pmk) => $pmk->mataKuliah?->nama_mk ?? '')->filter()->implode(', ');
        $mkNilai = $mataKuliahs->map(fn ($pmk) => $pmk->huruf_nilai ?? $row->snapshot_huruf_nilai ?? '-')->filter()->unique()->implode(', ');
        $totalSks = $mataKuliahs->map(fn ($pmk) => $pmk->mataKuliah?->sks ?? 0)->sum();

        $tglPengajuan = $row->created_at?->format('d/m/Y') ?? '-';
        $tglVerifikasi = $row->verified_at?->format('d/m/Y H:i') ?? '-';

        return [
            $no,
            $row->mahasiswa?->nim_nip ?? '-',
            $row->mahasiswa?->nama ?? '-',
            $row->prodi?->nama ?? '-',
            $row->nama_lomba ?? '-',
            $row->bidang?->nama ?? '-',
            $row->tingkatan?->nama ?? '-',
            $row->tahapan?->nama ?? '-',
            $tglPengajuan,
            $row->getStatusLabel(),
            $totalSks ?: ($row->snapshot_rentang_sks ?? '-'),
            $mkNames ?: '-',
            $mkNilai ?: ($row->snapshot_huruf_nilai ?? '-'),
            $row->link_sertifikat ?? ($row->file_sertifikat ? basename($row->file_sertifikat) : '-'),
            $row->sk_file_name ?? $row->link_sk_konversi ?? '-',
            $row->verifikator?->nama ?? '-',
            $tglVerifikasi,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FF1E3A5F'],
                ],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
            ],
        ];
    }
}
