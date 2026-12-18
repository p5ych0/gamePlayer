<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\History;

use P5ych0\GamePlayer\Support\ScalarData;

final readonly class HistoryPage
{
    public array $items;

    public function __construct(array $items, public ?HistoryCursor $next)
    {
        $this->items = ScalarData::copy($items);
    }

    public function toArray(): array
    {
        return ['items' => $this->items, 'next' => $this->next?->toArray()];
    }
}
