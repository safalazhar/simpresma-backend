<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $userId = DB::table('users')
            ->where('email', 'multi@fasilkom.unej.ac.id')
            ->value('id');

        if (!$userId) {
            return;
        }

        DB::transaction(function () use ($userId): void {
            DB::table('verifikator_prodi')
                ->where('user_id', $userId)
                ->orWhere('assigned_by', $userId)
                ->delete();
            DB::table('role_history')
                ->where('user_id', $userId)
                ->orWhere('changed_by', $userId)
                ->delete();
            DB::table('personal_access_tokens')
                ->where('tokenable_type', \App\Models\User::class)
                ->where('tokenable_id', $userId)
                ->delete();
            DB::table('sessions')->where('user_id', $userId)->delete();
            DB::table('password_reset_tokens')
                ->where('email', 'multi@fasilkom.unej.ac.id')
                ->delete();
            DB::table('users')->where('id', $userId)->delete();
        });
    }

    public function down(): void
    {
        // The removed account is a demo fixture and is intentionally not restored.
    }
};
