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

        $repairs = [];
        $ids = [
            'lms_quiz' => 'quiz_id',
            'lms_quiz_soal' => 'soal_id',
            'lms_quiz_attempts' => 'attempt_id',
            'lms_quiz_jawaban' => 'jawaban_id',
        ];

        foreach ($ids as $table => $id) {
            $primary = collect(DB::select("SHOW INDEX FROM {$table} WHERE Key_name = 'PRIMARY'"))
                ->sortBy('Seq_in_index')->pluck('Column_name')->values()->all();
            $columns = collect(DB::select("SHOW COLUMNS FROM {$table}"));
            $column = $columns->firstWhere('Field', $id);
            if (! $column || ! preg_match('/^bigint(?:\(\d+\))? unsigned$/i', $column->Type)) {
                throw new RuntimeException("Tipe kolom {$table}.{$id} tidak sesuai skema kuis.");
            }
            if ($primary !== [] && $primary !== [$id]) {
                throw new RuntimeException("Primary key {$table} bukan {$id}.");
            }

            $autoIncrement = str_contains(strtolower($column->Extra), 'auto_increment');
            if ($primary === [$id] && $autoIncrement) {
                continue;
            }
            if ($columns->contains(fn ($other) => $other->Field !== $id
                && str_contains(strtolower($other->Extra), 'auto_increment'))) {
                throw new RuntimeException("Tabel {$table} sudah memiliki AUTO_INCREMENT pada kolom lain.");
            }
            if (DB::table($table)->whereNull($id)->orWhere($id, 0)->exists()
                || ($primary === [] && DB::table($table)->select($id)
                    ->groupBy($id)->havingRaw('COUNT(*) > 1')->exists())) {
                throw new RuntimeException("ID {$table}.{$id} kosong, nol, atau duplikat. Tidak ada ID yang diubah.");
            }

            $clauses = [];
            if (! $autoIncrement) {
                $clauses[] = "MODIFY {$id} BIGINT UNSIGNED NOT NULL AUTO_INCREMENT";
            }
            if ($primary === []) {
                $clauses[] = "ADD PRIMARY KEY ({$id})";
            }
            $repairs[] = "ALTER TABLE {$table} ".implode(', ', $clauses);
        }

        foreach ($repairs as $sql) {
            DB::statement($sql);
        }
    }

    public function down(): void
    {
        // Pertahankan primary key dan AUTO_INCREMENT agar kuis lama tetap berfungsi.
    }
};
