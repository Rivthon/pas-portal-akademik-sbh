<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lms_quiz_soal', function (Blueprint $table) {
            $table->boolean('wajib_berkas')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('lms_quiz_soal', function (Blueprint $table) {
            $table->dropColumn('wajib_berkas');
        });
    }
};
