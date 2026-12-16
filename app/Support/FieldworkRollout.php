<?php

namespace App\Support;

final class FieldworkRollout
{
    public const START_DATE = '2027-03-01';

    public static function enabled(): bool
    {
        return now('Asia/Jakarta')->toDateString() >= self::START_DATE;
    }
}
