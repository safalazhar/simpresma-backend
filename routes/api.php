<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\GapuraAuthController;
use App\Http\Controllers\DokumenController;
use App\Http\Controllers\Kaprodi\KaprodiController;
use App\Http\Controllers\Mahasiswa\PengajuanController as MahasiswaPengajuanController;
use App\Http\Controllers\RefController;
use App\Http\Controllers\Shared\DashboardController;
use App\Http\Controllers\Shared\VerifikatorDirektoriController;
use App\Http\Controllers\TelegramWebhookController;
use App\Http\Controllers\Tendik\ExportController as TendikExportController;
use App\Http\Controllers\Tendik\PengajuanController as TendikPengajuanController;
use App\Http\Controllers\Verifikator\MatriksController as VerifikatorMatriksController;
use App\Http\Controllers\Verifikator\PengajuanController as VerifikatorPengajuanController;
use App\Http\Controllers\Wadek\AccessManagementController;
use App\Http\Controllers\Wadek\BidangMataKuliahController;
use App\Http\Controllers\Wadek\ExportController as WadekExportController;
use App\Http\Controllers\Wadek\MatriksController as WadekMatriksController;
use App\Http\Controllers\Wadek\MonitoringController as WadekMonitoringController;
use App\Http\Controllers\Wadek\VerifikatorController as WadekVerifikatorController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('health', function () {
    $dbOk = true;
    try {
        DB::connection()->getPdo();
    } catch (\Throwable) {
        $dbOk = false;
    }

    $cacheOk = true;
    try {
        Cache::put('health_check', true, 10);
        $cacheOk = Cache::get('health_check') === true;
    } catch (\Throwable) {
        $cacheOk = false;
    }

    $allHealthy = $dbOk && $cacheOk;

    return response()->json([
        'status' => $allHealthy ? 'healthy' : 'unhealthy',
        'timestamp' => now()->toISOString(),
        'services' => [
            'database' => $dbOk ? 'connected' : 'disconnected',
            'cache' => $cacheOk ? 'connected' : 'disconnected',
            'telegram' => !empty(config('services.telegram.bot_token')) ? 'configured' : 'unconfigured',
        ],
    ], $allHealthy ? 200 : 503);
});

Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:login');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:login');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:login');
    Route::get('mock-accounts', [AuthController::class, 'mockAccounts']);
    Route::post('mock-login', [AuthController::class, 'mockLogin'])->middleware('throttle:login');
    Route::get('gapura/redirect', [GapuraAuthController::class, 'redirect']);
    Route::get('gapura/callback', [GapuraAuthController::class, 'callback']);
});

Route::post('telegram/webhook', [TelegramWebhookController::class, 'handle'])->middleware('throttle:telegram-webhook');

Route::prefix('ref')->middleware('throttle:api')->group(function () {
    Route::get('prodi', [RefController::class, 'prodi']);
    Route::get('tingkatan', [RefController::class, 'tingkatan']);
    Route::get('tahapan', [RefController::class, 'tahapan']);
    Route::get('bidang', [RefController::class, 'bidang']);
    Route::get('bidang-mapping', [RefController::class, 'bidangMapping']);
    Route::get('matriks', [RefController::class, 'matriks']);
    Route::get('mata-kuliah', [RefController::class, 'mataKuliah']);
});

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::put('profile', [AuthController::class, 'updateProfile']);
        Route::post('switch-role', [AuthController::class, 'switchRole']);
        Route::post('connect-telegram', [AuthController::class, 'connectTelegram']);
        Route::post('disconnect-telegram', [AuthController::class, 'disconnectTelegram']);
    });

    Route::get('pengajuan/{id}/dokumen/{type}', [DokumenController::class, 'show']);

    Route::middleware('role:mahasiswa')->prefix('mahasiswa')->group(function () {
        Route::get('dashboard', [MahasiswaPengajuanController::class, 'dashboard']);
        Route::get('pengajuan', [MahasiswaPengajuanController::class, 'index']);
        Route::post('pengajuan', [MahasiswaPengajuanController::class, 'store'])->middleware('throttle:submissions');
        Route::get('pengajuan/{id}', [MahasiswaPengajuanController::class, 'show']);
        Route::post('pengajuan/{id}/pilih-matkul', [MahasiswaPengajuanController::class, 'pilihMataKuliah']);
        Route::post('pengajuan/{id}/revisi', [MahasiswaPengajuanController::class, 'revisi']);
        Route::put('pengajuan/{id}', [MahasiswaPengajuanController::class, 'revisi']);
        Route::get('pengajuan/{id}/download-sk', [MahasiswaPengajuanController::class, 'downloadSk']);
    });

    Route::middleware('role:verifikator')->prefix('verifikator')->group(function () {
        Route::get('dashboard', [VerifikatorPengajuanController::class, 'dashboard']);
        Route::get('pengajuan', [VerifikatorPengajuanController::class, 'index']);
        Route::get('pengajuan/{id}', [VerifikatorPengajuanController::class, 'show']);
        Route::post('pengajuan/{id}/terima', [VerifikatorPengajuanController::class, 'terima']);
        Route::post('pengajuan/{id}/tolak', [VerifikatorPengajuanController::class, 'tolak']);

        Route::get('matriks', [VerifikatorMatriksController::class, 'index']);
        Route::post('matriks', [VerifikatorMatriksController::class, 'store']);
        Route::put('matriks/{id}', [VerifikatorMatriksController::class, 'update']);
        Route::delete('matriks/{id}', [VerifikatorMatriksController::class, 'destroy']);
    });

    Route::middleware('role:tendik')->prefix('tendik')->group(function () {
        Route::get('dashboard', [TendikPengajuanController::class, 'dashboard']);
        Route::get('monitoring', [TendikPengajuanController::class, 'monitoring']);
        Route::get('pengajuan', [TendikPengajuanController::class, 'index']);
        Route::get('pengajuan/{id}', [TendikPengajuanController::class, 'show']);
        Route::post('pengajuan/{id}/upload-sk', [TendikPengajuanController::class, 'uploadSk']);
        Route::post('pengajuan/{id}/finalisasi', [TendikPengajuanController::class, 'finalisasi']);
        Route::get('export', [TendikExportController::class, 'export']);
    });

    Route::middleware('role:wadek')->prefix('wadek')->group(function () {
        Route::get('dashboard', [WadekMonitoringController::class, 'dashboard']);
        Route::get('monitoring', [WadekMonitoringController::class, 'monitoring']);
        Route::get('monitoring/{id}', [WadekMonitoringController::class, 'show']);
        Route::get('rekap', [WadekMonitoringController::class, 'rekap']);
        Route::get('konversi', [WadekMonitoringController::class, 'konversi']);
        Route::get('performa-verifikator', [WadekMonitoringController::class, 'performaVerifikator']);

        Route::get('accounts', [AccessManagementController::class, 'index']);
        Route::post('accounts/{id}/roles', [AccessManagementController::class, 'grantRole']);
        Route::delete('accounts/{id}/roles/{role}', [AccessManagementController::class, 'revokeRole']);

        Route::get('matriks', [WadekMatriksController::class, 'index']);

        Route::get('verifikator', [WadekVerifikatorController::class, 'index']);
        Route::post('verifikator', [WadekVerifikatorController::class, 'store']);
        Route::delete('verifikator/{id}', [WadekVerifikatorController::class, 'destroy']);

        Route::get('bidang', [BidangMataKuliahController::class, 'listBidang']);
        Route::post('bidang', [BidangMataKuliahController::class, 'storeBidang']);
        Route::put('bidang/{id}', [BidangMataKuliahController::class, 'updateBidang']);
        Route::delete('bidang/{id}', [BidangMataKuliahController::class, 'destroyBidang']);

        Route::get('bidang-mata-kuliah', [BidangMataKuliahController::class, 'index']);
        Route::post('bidang-mata-kuliah', [BidangMataKuliahController::class, 'store']);
        Route::put('bidang-mata-kuliah/{id}', [BidangMataKuliahController::class, 'update']);
        Route::delete('bidang-mata-kuliah/{id}', [BidangMataKuliahController::class, 'destroy']);

        Route::get('export', [WadekExportController::class, 'export']);
    });

    Route::middleware('role:kaprodi')->prefix('kaprodi')->group(function () {
        Route::get('dashboard', [KaprodiController::class, 'dashboard']);
        Route::get('monitoring', [KaprodiController::class, 'monitoring']);
        Route::get('monitoring/{id}', [KaprodiController::class, 'show']);
        Route::get('rekap', [KaprodiController::class, 'rekap']);
        Route::get('konversi', [KaprodiController::class, 'konversi']);
        Route::get('performa-verifikator', [KaprodiController::class, 'performaVerifikator']);
        Route::get('matriks', [KaprodiController::class, 'matriks']);
        Route::get('export', [KaprodiController::class, 'export']);
    });

    Route::middleware('role:admin,wadek')->prefix('admin')->group(function () {
        Route::get('users', [AdminController::class, 'index']);
        Route::post('users/{id}/roles', [AdminController::class, 'assignRole']);
        Route::delete('users/{id}/roles/{roleName}', [AdminController::class, 'revokeRole']);
        Route::post('users/{id}/verifikator-prodi', [AdminController::class, 'assignVerifikatorProdi']);
        Route::delete('users/{id}/verifikator-prodi/{prodiId}', [AdminController::class, 'revokeVerifikatorProdi']);
        Route::get('role-history', [AdminController::class, 'roleHistory']);
        Route::get('available-roles', [AdminController::class, 'availableRoles']);
    });

    Route::get('dashboard/statistik', [DashboardController::class, 'statistik']);
    Route::get('direktori-verifikator', [VerifikatorDirektoriController::class, 'index']);
});
