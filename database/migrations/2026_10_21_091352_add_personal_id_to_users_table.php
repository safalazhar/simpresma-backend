<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'personal_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('personal_id', 64)->nullable()->unique()->after('id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'personal_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('personal_id');
            });
        }
    }
};
