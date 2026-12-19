<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\History;

use InvalidArgumentException;
use P5ych0\GamePlayer\Storage\RecordKind;

final readonly class HistoryCursor
{
    public function __construct(public int $timestamp, public int $sequence)
    {
        if ($timestamp < 1 || $sequence < 1) {
            throw new InvalidArgumentException('Invalid history cursor.');
        }
    }

    /** Movement order follows the immutable journal even under clock skew. */
    public static function sortKey(RecordKind $kind, int $timestamp, int $sequence): array
    {
        return $kind === RecordKind::Journal ? [$sequence, $timestamp] : [$timestamp, $sequence];
    }

    public function toArray(): array
    {
        return ['timestamp' => $this->timestamp, 'sequence' => $this->sequence];
    }
}
