<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('krs', function (Blueprint $table) {
            $table->decimal('remedial_uts', 5, 2)->nullable();
            $table->decimal('remedial_uas', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('krs', function (Blueprint $table) {
            $table->dropColumn(['remedial_uts', 'remedial_uas']);
        });
    }
};
