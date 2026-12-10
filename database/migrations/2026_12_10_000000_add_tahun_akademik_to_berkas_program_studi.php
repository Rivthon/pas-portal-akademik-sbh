<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('berkas_program_studi', function (Blueprint $table) {
            // Legacy databases may not have an index on tahun_ajaran.ta_id.
            $table->integer('ta_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('berkas_program_studi', function (Blueprint $table) {
            $table->dropIndex(['ta_id']);
            $table->dropColumn('ta_id');
        });
    }
};
