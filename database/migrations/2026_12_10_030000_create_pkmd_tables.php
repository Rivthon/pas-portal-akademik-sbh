<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pkmd_periode', function (Blueprint $table) {
            $table->id();
            $table->integer('ta_id')->index();
            $table->string('nama');
            $table->date('mulai');
            $table->date('selesai');
            $table->timestamps();
        });
        Schema::create('pkmd_petugas', function (Blueprint $table) {
            $table->foreignId('periode_id')->constrained('pkmd_periode')->cascadeOnDelete();
            $table->integer('dosen_id');
            $table->string('peran', 15);
            $table->unique(['periode_id', 'dosen_id', 'peran']);
        });
        Schema::create('pkmd_kelompok', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periode_id')->constrained('pkmd_periode')->cascadeOnDelete();
            $table->string('nama');
            $table->string('lokasi');
            $table->integer('dpl_id');
            $table->unique(['periode_id', 'nama']);
        });
        Schema::create('pkmd_peserta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periode_id')->constrained('pkmd_periode')->cascadeOnDelete();
            $table->foreignId('kelompok_id')->constrained('pkmd_kelompok')->restrictOnDelete();
            $table->integer('mahasiswa_id');
            $table->decimal('nilai_akhir', 5, 2)->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->integer('finalized_by')->nullable();
            $table->unique(['periode_id', 'mahasiswa_id']);
        });
        Schema::create('pkmd_penilaian', function (Blueprint $table) {
            $table->foreignId('peserta_id')->constrained('pkmd_peserta')->cascadeOnDelete();
            $table->integer('dosen_id');
            $table->json('skor');
            $table->text('catatan')->nullable();
            $table->timestamps();
            $table->primary(['peserta_id', 'dosen_id']);
        });
        Schema::create('pkmd_kegiatan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('peserta_id')->constrained('pkmd_peserta')->cascadeOnDelete();
            $table->date('tanggal');
            $table->string('jenis', 15);
            $table->text('isi');
            $table->string('file')->nullable();
            $table->string('status', 15)->default('menunggu');
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['pkmd_kegiatan', 'pkmd_penilaian', 'pkmd_peserta', 'pkmd_kelompok', 'pkmd_petugas', 'pkmd_periode'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
