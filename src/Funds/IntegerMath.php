<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use OverflowException;

final readonly class IntegerMath
{
    public static function add(int $left, int $right): int
    {
        if (($right > 0 && $left > PHP_INT_MAX - $right) || ($right < 0 && $left < PHP_INT_MIN - $right)) {
            throw new OverflowException('Exact integer arithmetic overflow.');
        }

        return $left + $right;
    }
}
