<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\History;

use InvalidArgumentException;

final readonly class HistoryCursor
{
    public function __construct(public int $timestamp, public int $sequence)
    {
        if ($timestamp < 1 || $sequence < 1) {
            throw new InvalidArgumentException('Invalid history cursor.');
        }
    }

    public function toArray(): array
    {
        return ['timestamp' => $this->timestamp, 'sequence' => $this->sequence];
    }
}
