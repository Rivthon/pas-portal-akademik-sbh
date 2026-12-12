<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kkn_periode', function (Blueprint $t) {
            $t->id();
            $t->integer('ta_id')->index();
            $t->integer('koordinator_id')->index();
            $t->string('nama');
            $t->date('mulai');
            $t->date('selesai');
        });
        Schema::create('kkn_kelompok', function (Blueprint $t) {
            $t->id();
            $t->foreignId('periode_id')->constrained('kkn_periode')->restrictOnDelete();
            $t->string('nama');
            $t->string('lokasi');
            $t->integer('dpl_id')->index();
            $t->integer('ketua_id');
            $t->unique(['periode_id', 'nama']);
        });
        Schema::create('kkn_peserta', function (Blueprint $t) {
            $t->foreignId('periode_id')->constrained('kkn_periode')->restrictOnDelete();
            $t->foreignId('kelompok_id')->constrained('kkn_kelompok')->restrictOnDelete();
            $t->integer('mahasiswa_id')->index();
            $t->primary(['periode_id', 'mahasiswa_id']);
        });
        Schema::create('kkn_lokakarya', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kelompok_id')->constrained('kkn_kelompok')->restrictOnDelete();
            $t->unsignedTinyInteger('tahap');
            $t->json('aspek');
            $t->unique(['kelompok_id', 'tahap']);
        });
        Schema::create('kkn_uji', function (Blueprint $t) {
            $t->foreignId('lokakarya_id')->constrained('kkn_lokakarya')->restrictOnDelete();
            $t->integer('dosen_id')->index();
            $t->json('skor')->nullable();
            $t->decimal('nilai', 5, 2)->nullable();
            $t->primary(['lokakarya_id', 'dosen_id']);
        });
        Schema::create('kkn_sejawat', function (Blueprint $t) {
            $t->foreignId('kelompok_id')->constrained('kkn_kelompok')->restrictOnDelete();
            $t->integer('penilai_id');
            $t->integer('dinilai_id');
            $t->decimal('nilai', 5, 2);
            $t->primary(['kelompok_id', 'penilai_id', 'dinilai_id']);
        });
        Schema::create('kkn_kiriman', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kelompok_id')->constrained('kkn_kelompok')->restrictOnDelete();
            $t->integer('mahasiswa_id');
            $t->string('jenis', 20);
            $t->date('tanggal');
            $t->text('isi');
            $t->string('file')->nullable();
            $t->string('status', 15)->default('menunggu');
            $t->text('catatan')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['kkn_kiriman', 'kkn_sejawat', 'kkn_uji', 'kkn_lokakarya', 'kkn_peserta', 'kkn_kelompok', 'kkn_periode'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
