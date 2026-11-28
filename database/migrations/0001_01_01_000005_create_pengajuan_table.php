<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengajuan', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('user_id');
            $table->unsignedTinyInteger('prodi_id');

            $table->string('nama_tim', 150)->nullable();
            $table->string('jenis', 20)->default('Individu');
            $table->string('no_whatsapp', 20);

            $table->string('nama_lomba', 200);
            $table->unsignedSmallInteger('bidang_id')->nullable();
            $table->unsignedTinyInteger('tingkatan_id');
            $table->unsignedTinyInteger('tahapan_id');
            $table->unsignedTinyInteger('semester')->nullable();
            $table->string('detail_juara', 50)->nullable();

            $table->unsignedTinyInteger('snapshot_min_sks')->nullable();
            $table->unsignedTinyInteger('snapshot_max_sks')->nullable();
            $table->string('snapshot_rentang_sks', 20)->nullable();
            $table->string('snapshot_huruf_nilai', 10)->nullable();

            $table->string('link_sertifikat', 500)->nullable();
            $table->string('file_sertifikat', 500)->nullable();
            $table->boolean('status_surat_tugas_mahasiswa')->default(false);
            $table->string('link_surat_tugas_mahasiswa', 500)->nullable();
            $table->string('file_surat_tugas_mahasiswa', 500)->nullable();
            $table->boolean('status_surat_tugas_dosen')->default(false);
            $table->string('link_surat_tugas_dosen', 500)->nullable();
            $table->string('file_surat_tugas_dosen', 500)->nullable();
            $table->string('link_poster', 500)->nullable();
            $table->string('file_poster', 500)->nullable();
            $table->string('link_sosmed', 500)->nullable();
            $table->text('keterangan')->nullable();

            $table->string('status', 30)->default('pending');

            $table->text('feedback_verifikator')->nullable();
            $table->unsignedBigInteger('verifikator_id')->nullable();
            $table->timestamp('verified_at')->nullable();

            $table->timestamp('matkul_selected_at')->nullable();

            $table->boolean('sk_uploaded')->default(false);
            $table->string('sk_file_name', 255)->nullable();
            $table->string('file_sk_konversi', 500)->nullable();
            $table->string('link_sk_konversi', 500)->nullable();
            $table->text('catatan_tendik')->nullable();
            $table->unsignedBigInteger('tendik_id')->nullable();
            $table->timestamp('processed_at')->nullable();

            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users');
            $table->foreign('prodi_id')->references('id')->on('prodi');
            $table->foreign('bidang_id')->references('id')->on('bidang_lomba')->nullOnDelete();
            $table->foreign('tingkatan_id')->references('id')->on('tingkatan_lomba');
            $table->foreign('tahapan_id')->references('id')->on('tahapan_lomba');
            $table->foreign('verifikator_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('tendik_id')->references('id')->on('users')->nullOnDelete();

            $table->index(['prodi_id', 'status'], 'idx_pengajuan_prodi_status');
            $table->index('user_id', 'idx_pengajuan_user');
        });

        Schema::create('pengajuan_mata_kuliah', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pengajuan_id');
            $table->unsignedBigInteger('mata_kuliah_id');
            $table->unsignedTinyInteger('sks_snapshot');
            $table->string('huruf_nilai', 10)->nullable();

            $table->unique(['pengajuan_id', 'mata_kuliah_id'], 'uq_pengajuan_mk');
            $table->foreign('pengajuan_id')->references('id')->on('pengajuan')->cascadeOnDelete();
            $table->foreign('mata_kuliah_id')->references('id')->on('mata_kuliah');
        });

        Schema::create('pengajuan_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pengajuan_id');
            $table->string('status', 30);
            $table->text('feedback')->nullable();
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign('pengajuan_id')->references('id')->on('pengajuan')->cascadeOnDelete();
            $table->foreign('changed_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengajuan_histories');
        Schema::dropIfExists('pengajuan_mata_kuliah');
        Schema::dropIfExists('pengajuan');
    }
};
