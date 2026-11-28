<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('pengajuan', 'catatan_tendik')) {
            Schema::table('pengajuan', function (Blueprint $table) {
                $table->text('catatan_tendik')->nullable()->after('link_sk_konversi');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pengajuan', 'catatan_tendik')) {
            Schema::table('pengajuan', function (Blueprint $table) {
                $table->dropColumn('catatan_tendik');
            });
        }
    }
};
