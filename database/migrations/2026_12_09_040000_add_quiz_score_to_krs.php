<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('krs', fn (Blueprint $table) => $table->decimal('quiz', 5, 2)->nullable());
        Schema::table('tahun_ajaran', fn (Blueprint $table) => $table->boolean('quiz_grading_enabled')->default(false));
        DB::table('tahun_ajaran')->where('status_ta', 1)->update(['quiz_grading_enabled' => true]);
    }

    public function down(): void
    {
        Schema::table('krs', fn (Blueprint $table) => $table->dropColumn('quiz'));
        Schema::table('tahun_ajaran', fn (Blueprint $table) => $table->dropColumn('quiz_grading_enabled'));
    }
};
