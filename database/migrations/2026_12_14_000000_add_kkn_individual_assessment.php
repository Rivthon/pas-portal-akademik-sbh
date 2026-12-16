<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kkn_rubrik_individu', function (Blueprint $table) {
            $table->foreignId('lokakarya_id')->constrained('kkn_lokakarya')->restrictOnDelete();
            $table->primary('lokakarya_id');
            $table->boolean('aktif')->default(false);
            $table->json('aspek');
        });
        Schema::create('kkn_nilai_individu', function (Blueprint $table) {
            $table->foreignId('lokakarya_id')->constrained('kkn_rubrik_individu', 'lokakarya_id')->restrictOnDelete();
            $table->integer('dosen_id');
            $table->integer('mahasiswa_id');
            $table->json('skor');
            $table->decimal('nilai', 5, 2);
            $table->primary(['lokakarya_id', 'dosen_id', 'mahasiswa_id'], 'kkn_nilai_individu_pk');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kkn_nilai_individu');
        Schema::dropIfExists('kkn_rubrik_individu');
    }
};
