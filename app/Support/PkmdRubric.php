<?php

namespace App\Support;

final class PkmdRubric
{
    public const LABELS = ['mmd' => 'Presentasi MMD', 'program' => 'Penyusunan dan Implementasi Program Kerja', 'laporan' => 'Laporan Akhir PKMD', 'hadir' => 'Kehadiran', 'presentasi' => 'Presentasi Hasil Kegiatan PKMD', 'logbook' => 'Logbook Individu'];

    public const RUBRICS = [
        'mmd' => [
            ['PPT Komunikatif', 10],
            ['Kemampuan berkomunikasi secara efektif', 20],
            ['Kemampuan berargumentasi', 20],
            ['Kesesuaian menentukan prioritas masalah', 15],
            ['Kesesuaian Program Ajuan dengan Hasil SMD', 20],
            ['Keaktifan dalam MMD', 15],
        ],
        'program' => [
            ['Kesesuaian antara Masalah dan Program Kerja', 20],
            ['Tingkat Kebermanfaatan Program Kerja', 20],
            ['Tingkat Penerimaan dan Keterlibatan Masyarakat pada Program Kerja', 20],
            ['Tingkat Kesesuaian Implementasi dan Indikator Keberhasilan Program', 20],
            ['Metode Implementasi Program', 20],
        ],
        'laporan' => [
            ['Kesesuaian sistematika penulisan', 25],
            ['Kesesuaian isi laporan kegiatan', 25],
            ['Ketajaman analisis', 25],
            ['Kelengkapan bukti dukung laporan', 25],
        ],
        'hadir' => [['Kehadiran', 100]],
        'presentasi' => [['Presentasi Hasil Kegiatan PKMD', 100]],
        'logbook' => [['Logbook Individu', 100]],
    ];

    public const WEIGHTS = ['hadir' => 10, 'mmd' => 15, 'program' => 30, 'presentasi' => 20, 'logbook' => 10, 'laporan' => 15];

    public static function total(string $key, array $scores): ?float
    {
        $total = 0;
        foreach (self::RUBRICS[$key] as $i => [, $weight]) {
            if (! isset($scores[$i])) {
                return null;
            }
            $total += (float) $scores[$i] * $weight / 100;
        }

        return $total;
    }

    public static function summary(array $reviewers, array $assessments): array
    {
        $components = [];
        $final = 0;
        $complete = count($reviewers) === 3;
        foreach (self::WEIGHTS as $key => $weight) {
            $values = [];
            foreach ($reviewers as $id) {
                $score = self::total($key, $assessments[$id][$key] ?? []);
                if ($score !== null) {
                    $values[] = $score;
                }
            }
            $average = count($values) === 3 ? array_sum($values) / 3 : null;
            $components[$key] = ['count' => count($values), 'score' => $average, 'weighted' => $average === null ? null : $average * $weight / 100];
            $complete = $complete && $average !== null;
            $final += $components[$key]['weighted'] ?? 0;
        }

        return ['components' => $components, 'final' => $complete ? round($final, 2) : null];
    }
}
