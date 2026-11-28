<?php

namespace App\Http\Controllers;

use App\Models\Pengajuan;
use App\Services\PdfGeneratorService;
use App\Services\PengajuanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class DokumenController extends Controller
{
    public function show(
        Request $request,
        int $id,
        string $type,
        PengajuanService $pengajuanService,
        PdfGeneratorService $pdfService
    ): Response {
        $pengajuan = Pengajuan::with(['mahasiswa', 'prodi', 'bidang', 'tingkatan', 'tahapan', 'mataKuliahs'])
            ->findOrFail($id);

        $this->authorizeAccess($request->user(), $pengajuan, $pengajuanService);

        $map = [
            'sertifikat' => ['file' => $pengajuan->file_sertifikat, 'link' => $pengajuan->link_sertifikat, 'label' => 'Sertifikat / Bukti Tahapan'],
            'surat_mahasiswa' => ['file' => $pengajuan->file_surat_tugas_mahasiswa, 'link' => $pengajuan->link_surat_tugas_mahasiswa, 'label' => 'Surat Tugas Mahasiswa'],
            'surat_dosen' => ['file' => $pengajuan->file_surat_tugas_dosen, 'link' => $pengajuan->link_surat_tugas_dosen, 'label' => 'Surat Tugas Dosen Pembimbing'],
            'poster' => ['file' => $pengajuan->file_poster, 'link' => $pengajuan->link_poster, 'label' => 'Poster Lomba'],
            'sk' => ['file' => $pengajuan->file_sk_konversi, 'link' => $pengajuan->link_sk_konversi, 'label' => 'SK Final Konversi Prestasi'],
        ];

        if (!isset($map[$type])) {
            abort(404, 'Tipe dokumen tidak dikenal.');
        }

        $doc = $map[$type];
        if ($type === 'sk' && !$pengajuan->sk_uploaded && $pengajuan->status !== 'selesai') {
            abort(404, 'SK final konversi belum diterbitkan.');
        }

        if ($doc['file'] && Storage::disk('local')->exists($doc['file'])) {
            $disposition = $request->boolean('download') ? 'attachment' : 'inline';
            $filename = $type === 'sk'
                ? ($pengajuan->sk_file_name ?: "SK_{$pengajuan->mahasiswa?->nim_nip}.pdf")
                : basename($doc['file']);

            return response()->file(Storage::disk('local')->path($doc['file']), [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            ]);
        }

        $title = $type === 'sk'
            ? 'SURAT KEPUTUSAN KONVERSI PRESTASI MAHASISWA'
            : strtoupper($doc['label']) . ' - SIMPRESMA UNEJ';

        $lines = [
            "ID Pengajuan : #{$pengajuan->id}",
            "Mahasiswa    : {$pengajuan->mahasiswa?->nama} ({$pengajuan->mahasiswa?->nim_nip})",
            "Program Studi: {$pengajuan->prodi?->nama}",
            "Nama Lomba   : {$pengajuan->nama_lomba}",
            "Bidang       : " . ($pengajuan->bidang?->nama ?? '-'),
            "Tingkatan    : {$pengajuan->tingkatan?->nama}",
            "Tahapan      : {$pengajuan->tahapan?->nama}",
            "Status       : {$pengajuan->getStatusLabel()}",
        ];

        if ($type === 'sk') {
            $mkList = $pengajuan->mataKuliahs->pluck('nama_mk')->implode(', ') ?: '-';
            $lines[] = "Mata Kuliah  : {$mkList}";
            $lines[] = "Nilai        : " . ($pengajuan->snapshot_huruf_nilai ?? '-');
            $lines[] = "Nama Berkas  : " . ($pengajuan->sk_file_name ?: 'SK_Konversi.pdf');
        } elseif ($doc['link']) {
            $lines[] = "Sumber Tautan: {$doc['link']}";
        }

        $pdfBytes = $pdfService->generateDocumentPdf($title, $lines);
        $filename = $type === 'sk'
            ? ($pengajuan->sk_file_name ?: "SK_{$pengajuan->mahasiswa?->nim_nip}.pdf")
            : ($doc['link'] ? basename(parse_url($doc['link'], PHP_URL_PATH) ?: "{$type}.pdf") : "{$type}_{$pengajuan->id}.pdf");

        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
        ]);
    }

    private function authorizeAccess($user, Pengajuan $pengajuan, PengajuanService $pengajuanService): void
    {
        if ($user->hasAnyRole(['wadek', 'tendik', 'admin'])) {
            return;
        }

        if ($user->hasRole('mahasiswa') && $pengajuan->user_id === $user->id) {
            return;
        }

        if ($user->hasRole('verifikator')) {
            $allowedProdiIds = $pengajuanService->getVerifikatorProdiIds($user);
            if ($allowedProdiIds->contains($pengajuan->prodi_id)) {
                return;
            }
        }

        if ($user->hasRole('kaprodi') && (int) $user->prodi_id === (int) $pengajuan->prodi_id) {
            return;
        }

        abort(403, 'Anda tidak memiliki hak akses untuk melihat dokumen pengajuan ini.');
    }
}
