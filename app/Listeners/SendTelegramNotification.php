<?php

namespace App\Listeners;

use App\Events\PengajuanStatusChanged;
use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendTelegramNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 2;

    public function __construct(
        protected TelegramService $telegram
    ) {}

    public function handle(PengajuanStatusChanged $event): void
    {
        $pengajuan = $event->pengajuan->load([
            'mahasiswa',
            'verifikator',
            'tendik',
            'bidang',
            'tingkatan',
            'tahapan',
            'prodi',
        ]);

        $newStatus = $event->newStatus;
        $namaMhs = $pengajuan->mahasiswa?->nama ?? 'Mahasiswa';
        $namaLomba = $pengajuan->nama_lomba ?? '-';
        $prodi = $pengajuan->prodi?->singkatan ?? '-';

        $mhsChatId = $pengajuan->mahasiswa?->telegram_chat_id;

        if ($mhsChatId && in_array($newStatus, ['pending', 'diterima', 'ditolak', 'terkonversi', 'selesai'], true)) {
            $mhsText = $this->buildMahasiswaMessage($newStatus, $namaLomba, $pengajuan);
            $this->telegram->sendMessage($mhsChatId, $mhsText);
        }

        if ($newStatus === 'pending') {
            $this->notifyVerifikator($namaLomba, $namaMhs, $prodi, (int) $pengajuan->prodi_id, $pengajuan->id);
        }

        if (in_array($newStatus, ['diterima', 'terkonversi'], true)) {
            $this->notifyTendik($namaLomba, $namaMhs, $prodi, $pengajuan->id);
        }
    }

    protected function buildMahasiswaMessage(string $status, string $namaLomba, $pengajuan): string
    {
        $botName = config('services.telegram.bot_username', 'simpresma_unej_bot');
        $bidangName = $pengajuan->bidang?->nama ?? '-';

        return match ($status) {
            'pending' => implode("\n", [
                "<b>Pengajuan Prestasi Terkirim</b>",
                "",
                "Halo <b>{$pengajuan->mahasiswa?->nama}</b>,",
                "Pengajuan prestasi Anda telah dikirim ke sistem SIMPRESMA.",
                "Lomba: {$namaLomba} | Bidang: {$bidangName}",
                "Status: Menunggu Verifikasi",
                "",
                "— SIMPRESMA @{$botName}",
            ]),

            'diterima' => implode("\n", [
                "<b>Pengajuan Disetujui</b>",
                "",
                "Halo <b>{$pengajuan->mahasiswa?->nama}</b>,",
                "Pengajuan \"{$namaLomba}\" telah disetujui oleh Dosen Verifikator.",
                "Bidang: {$bidangName}",
                "Silakan pilih mata kuliah konversi di portal SIMPRESMA.",
                "",
                "— SIMPRESMA @{$botName}",
            ]),

            'ditolak' => implode("\n", [
                "<b>Pengajuan Perlu Perbaikan</b>",
                "",
                "Halo <b>{$pengajuan->mahasiswa?->nama}</b>,",
                "Pengajuan \"{$namaLomba}\" ditolak / perlu perbaikan.",
                "Alasan: {$pengajuan->feedback_verifikator}",
                "Silakan perbaiki dan ajukan ulang di portal SIMPRESMA.",
                "",
                "— SIMPRESMA @{$botName}",
            ]),

            'terkonversi' => implode("\n", [
                "<b>Pilihan Mata Kuliah Tersimpan</b>",
                "",
                "Halo <b>{$pengajuan->mahasiswa?->nama}</b>,",
                "Pilihan mata kuliah untuk \"{$namaLomba}\" telah tersimpan dan diteruskan ke Tendik untuk penerbitan SK.",
                "",
                "— SIMPRESMA @{$botName}",
            ]),

            'selesai' => implode("\n", [
                "<b>SK Final Konversi Tersedia</b>",
                "",
                "Halo <b>{$pengajuan->mahasiswa?->nama}</b>,",
                "SK Final untuk \"{$namaLomba}\" sudah tersedia dan dapat diunduh.",
                "",
                "— SIMPRESMA @{$botName}",
            ]),

            default => "Update status pengajuan: {$namaLomba} -> {$status}",
        };
    }

    protected function notifyVerifikator(string $namaLomba, string $namaMhs, string $prodi, int $prodiId, int $pengajuanId): void
    {
        $verifikatorUsers = User::whereHas('verifikatorProdis', fn ($q) => $q->where('prodi_id', $prodiId)->where('is_active', 1))
            ->whereNotNull('telegram_chat_id')
            ->get();

        $botName = config('services.telegram.bot_username', 'simpresma_unej_bot');
        $text = "<b>Pengajuan Baru (#{$pengajuanId})</b>\nMahasiswa: {$namaMhs} ({$prodi})\nLomba: {$namaLomba}\n— SIMPRESMA @{$botName}";

        foreach ($verifikatorUsers as $u) {
            $this->telegram->sendMessage($u->telegram_chat_id, $text);
        }
    }

    protected function notifyTendik(string $namaLomba, string $namaMhs, string $prodi, int $pengajuanId): void
    {
        $tendikUsers = User::whereHas('roles', fn ($q) => $q->where('name', 'tendik'))
            ->whereNotNull('telegram_chat_id')
            ->get();

        $botName = config('services.telegram.bot_username', 'simpresma_unej_bot');
        $text = "<b>Pengajuan Siap Diproses SK (#{$pengajuanId})</b>\nMahasiswa: {$namaMhs} ({$prodi})\nLomba: {$namaLomba}\n— SIMPRESMA @{$botName}";

        foreach ($tendikUsers as $tendik) {
            $this->telegram->sendMessage($tendik->telegram_chat_id, $text);
        }
    }
}
