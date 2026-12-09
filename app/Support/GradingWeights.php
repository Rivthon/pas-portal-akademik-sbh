<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class GradingWeights
{
    public static function validate(Request $request): array
    {
        $data = $request->validate([
            'program_studi_id' => 'required',
            'matakuliah_id' => 'required',
            'persen_tugas' => 'required|numeric|min:0|max:100|decimal:0,2',
            'persen_uts' => 'required|numeric|min:0|max:100|decimal:0,2',
            'persen_uas' => 'required|numeric|min:0|max:100|decimal:0,2',
            'persen_absen' => 'required|numeric|min:0|max:100|decimal:0,2',
            'persen_praktik' => 'nullable|numeric|min:0|max:100|decimal:0,2',
        ]);

        $total = 0;
        foreach (['tugas', 'uts', 'uas', 'absen', 'praktik'] as $component) {
            $total += (int) round(($data['persen_'.$component] ?? 0) * 100);
        }

        if ($total !== 10000) {
            $formatted = number_format($total / 100, 2, ',', '.');
            throw ValidationException::withMessages([
                'bobot' => "Total bobot harus tepat 100%. Total saat ini {$formatted}%.",
            ]);
        }

        return $data;
    }
}
