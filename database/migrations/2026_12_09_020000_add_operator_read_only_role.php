<?php

use App\Support\OperatorAccess;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        OperatorAccess::install();
    }

    public function down(): void
    {
        // Pertahankan role Operator dan penugasannya pada pengguna.
    }
};
