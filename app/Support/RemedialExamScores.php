<?php

namespace App\Support;

use App\Models\Krs;

final class RemedialExamScores
{
    public static function rules(): array
    {
        return [
            'remedial_uts' => ['sometimes', 'array'],
            'remedial_uas' => ['sometimes', 'array'],
            'remedial_uts.*' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
            'remedial_uas.*' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
        ];
    }

    public static function forKrs(Krs $krs, array $input): array
    {
        $scores = [];
        foreach (['remedial_uts', 'remedial_uas'] as $field) {
            $values = $input[$field] ?? [];
            $value = array_key_exists($krs->mahasiswa_id, $values)
                ? $values[$krs->mahasiswa_id] : $krs->{$field};
            $scores[$field] = $value === '' ? null : $value;
        }

        return $scores;
    }
}
