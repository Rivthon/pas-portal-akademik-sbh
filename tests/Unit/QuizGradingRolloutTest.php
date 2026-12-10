<?php

namespace Tests\Unit;

use App\Support\QuizGradingRollout;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class QuizGradingRolloutTest extends TestCase
{
    public function test_quiz_starts_in_march_only_for_activated_eligible_periods(): void
    {
        $before = new DateTimeImmutable('2027-02-28T23:59:59+07:00');
        $start = new DateTimeImmutable('2027-03-01T00:00:00+07:00');

        self::assertFalse(QuizGradingRollout::enabled('2026-2027', 'Genap', true, $before));
        self::assertFalse(QuizGradingRollout::enabled('2026-2027', 'Ganjil', true, $start));
        self::assertFalse(QuizGradingRollout::enabled('2026/2027', 'Genap', false, $start));
        self::assertTrue(QuizGradingRollout::enabled('2026/2027', 'Genap', true, $start));
        self::assertTrue(QuizGradingRollout::enabled('2027-2028', 'Ganjil', true, $start));
        self::assertFalse(QuizGradingRollout::enabled('2025/2026', 'Genap', true, $start));
    }
}
