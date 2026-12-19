<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\History;

use InvalidArgumentException;
use P5ych0\GamePlayer\Storage\RecordKind;

final readonly class HistoryQuery
{
    public function __construct(public int $from = 1, public int $until = PHP_INT_MAX, public ?string $type = null,
        public ?string $engineId = null, public ?string $matchId = null, public ?string $profile = null,
        public ?string $assetId = null, public int $limit = 50, public ?HistoryCursor $after = null)
    {
        if ($from < 1 || $until < $from || $limit < 1 || $limit > 1000) {
            throw new InvalidArgumentException('Invalid history period or page size.');
        }
    }

    public function filters(): array
    {
        return ['type' => $this->type, 'engine_id' => $this->engineId, 'match_id' => $this->matchId,
            'profile' => $this->profile, 'asset_id' => $this->assetId];
    }

    public function matches(array $row, RecordKind $kind): bool
    {
        if ($row['timestamp'] < $this->from || $row['timestamp'] > $this->until) {
            return false;
        }
        foreach ($this->filters() as $field => $value) {
            if ($value !== null && ($row[$field] ?? null) !== $value) {
                return false;
            }
        }

        return $this->after === null
            || HistoryCursor::sortKey($kind, $row['timestamp'], $row['sequence'])
            > HistoryCursor::sortKey($kind, $this->after->timestamp, $this->after->sequence);
    }
}
