<?php

namespace Tests\Unit;

use App\Support\PkmdRubric;
use PHPUnit\Framework\TestCase;

class PkmdRubricTest extends TestCase
{
    public function test_rubric_weights_and_complete_assessments_include_a_real_zero(): void
    {
        $this->assertSame(65.0, PkmdRubric::total('mmd', [100, 0, 100, 0, 100, 100]));
        $this->assertNull(PkmdRubric::total('mmd', [100, null, 100, 0, 100, 100]));
        $scores = array_map(fn ($rubric) => array_fill(0, count($rubric), 100), PkmdRubric::RUBRICS);
        $this->assertNull(PkmdRubric::summary([1, 2, 3], [1 => $scores, 2 => $scores])['final']);
        $third = array_replace($scores, ['hadir' => [0], 'program' => [0, 0, 0, 0, 0]]);
        $result = PkmdRubric::summary([1, 2, 3], [1 => $scores, 2 => $scores, 3 => $third]);
        $this->assertSame(86.67, $result['final']);
        $this->assertSame(3, $result['components']['hadir']['count']);
    }
}
