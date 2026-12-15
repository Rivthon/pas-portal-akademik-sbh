<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (['penilaian', 'saran'] as $table) {
            $column = DB::selectOne("SHOW COLUMNS FROM `{$table}` LIKE 'id'");
            if (! $column || str_contains($column->Extra, 'auto_increment')) {
                continue;
            }
            if (! preg_match('/^(?:bigint|int)(?:\(\d+\))?(?: unsigned)?$/i', $column->Type)) {
                throw new RuntimeException("Tipe ID tabel {$table} tidak sesuai untuk AUTO_INCREMENT.");
            }
            $primary = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = 'PRIMARY'");
            if ($primary && (count($primary) !== 1 || $primary[0]->Column_name !== 'id')) {
                throw new RuntimeException("Primary key tabel {$table} bukan kolom id.");
            }
            if (! $primary && DB::table($table)->select('id')->groupBy('id')->havingRaw('COUNT(*) > 1')->exists()) {
                throw new RuntimeException("Ada ID duplikat pada tabel {$table}. Periksa datanya sebelum melanjutkan migrasi.");
            }
            $addPrimary = $primary ? '' : ', ADD PRIMARY KEY (`id`)';
            DB::statement("ALTER TABLE `{$table}` MODIFY `id` {$column->Type} NOT NULL AUTO_INCREMENT{$addPrimary}");
        }
    }

    public function down(): void
    {
        // Pertahankan kemampuan menyimpan EDOM pada versi sebelumnya.
    }
};
