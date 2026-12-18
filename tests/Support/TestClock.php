<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Support;

use P5ych0\GamePlayer\Runtime\Clock;

final class TestClock implements Clock
{
    public int $timestamp = 1800000000;

    public function now(): int
    {
        return $this->timestamp;
    }
}
