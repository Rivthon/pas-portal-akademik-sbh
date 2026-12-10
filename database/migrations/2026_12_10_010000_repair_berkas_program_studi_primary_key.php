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

        $columns = collect(DB::select('SHOW COLUMNS FROM berkas_program_studi'));
        $id = $columns->firstWhere('Field', 'id');
        $primary = collect(DB::select("SHOW INDEX FROM berkas_program_studi WHERE Key_name = 'PRIMARY'"))
            ->sortBy('Seq_in_index')->pluck('Column_name')->values()->all();

        if (! $id || ! preg_match('/^bigint(?:\(\d+\))? unsigned$/i', $id->Type)
            || ($primary !== [] && $primary !== ['id'])) {
            throw new RuntimeException('Struktur berkas_program_studi.id tidak sesuai; tidak ada data yang diubah.');
        }

        $autoIncrement = str_contains(strtolower($id->Extra), 'auto_increment');
        if ($primary === ['id'] && $autoIncrement) {
            return;
        }

        if (DB::table('berkas_program_studi')->whereNull('id')->orWhere('id', 0)->exists()
            || ($primary === [] && DB::table('berkas_program_studi')->select('id')
                ->groupBy('id')->havingRaw('COUNT(*) > 1')->exists())) {
            throw new RuntimeException('Ada ID berkas kosong, nol, atau duplikat; tidak ada ID yang diubah.');
        }

        $clauses = [];
        if (! $autoIncrement) {
            $clauses[] = 'MODIFY id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT';
        }
        if ($primary === []) {
            $clauses[] = 'ADD PRIMARY KEY (id)';
        }

        DB::statement('ALTER TABLE berkas_program_studi '.implode(', ', $clauses));
    }

    public function down(): void
    {
        // Jangan hapus primary key atau kemampuan pembuatan ID berkas.
    }
};
