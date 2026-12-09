<?php

namespace Tests\Unit;

use App\Events\PengajuanStatusChanged;
use App\Listeners\SendTelegramNotification;
use App\Models\Pengajuan;
use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class TelegramNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_tendik_is_notified_only_after_student_selects_courses(): void
    {
        $mahasiswa = User::where('email', 'mhs.si@fasilkom.unej.ac.id')->firstOrFail();
        $verifikator = User::where('email', 'verifikator.si@fasilkom.unej.ac.id')->firstOrFail();
        $tendik = User::where('email', 'tendik@fasilkom.unej.ac.id')->firstOrFail();

        $mahasiswa->update(['telegram_chat_id' => null]);
        $tendik->update(['telegram_chat_id' => '987654321']);

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->with('987654321', Mockery::type('string'))
            ->andReturn(true);

        $pengajuan = new Pengajuan([
            'user_id' => $mahasiswa->id,
            'prodi_id' => $mahasiswa->prodi_id,
            'verifikator_id' => $verifikator->id,
            'nama_lomba' => 'Test Prestasi',
        ]);
        $pengajuan->id = 42;
        $listener = new SendTelegramNotification($telegram);

        $listener->handle(new PengajuanStatusChanged($pengajuan, 'diterima', $verifikator));
        $listener->handle(new PengajuanStatusChanged($pengajuan, 'terkonversi', $mahasiswa));
    }
}
