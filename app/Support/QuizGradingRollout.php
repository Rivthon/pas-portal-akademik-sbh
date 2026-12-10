<?php

namespace App\Support;

use DateTimeInterface;

final class QuizGradingRollout
{
    public const START_DATE = '2027-03-01';

    public static function eligiblePeriod(string $tahun, string $semester): bool
    {
        if (! preg_match('/^\s*(\d{4})\s*[-\/–]\s*(\d{4})\s*$/u', $tahun, $matches)) {
            return false;
        }

        $startYear = (int) $matches[1];
        $semester = strtolower(trim($semester));

        return (int) $matches[2] === $startYear + 1
            && in_array($semester, ['ganjil', 'genap'], true)
            && ($startYear > 2026 || ($startYear === 2026 && $semester === 'genap'));
    }

    public static function enabled(string $tahun, string $semester, bool $activated, DateTimeInterface $now): bool
    {
        return $activated
            && $now->format('Y-m-d') >= self::START_DATE
            && self::eligiblePeriod($tahun, $semester);
    }
}
