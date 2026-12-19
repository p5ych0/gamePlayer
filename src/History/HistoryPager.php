<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\History;

use P5ych0\GamePlayer\Storage\RecordKind;

final readonly class HistoryPager
{
    public function page(array $records, HistoryQuery $query, RecordKind $kind): HistoryPage
    {
        $records = array_values(array_filter($records, static fn (array $row): bool => $query->matches($row, $kind)));
        usort($records, static fn (array $left, array $right): int =>
            HistoryCursor::sortKey($kind, $left['timestamp'], $left['sequence'])
            <=> HistoryCursor::sortKey($kind, $right['timestamp'], $right['sequence']));

        return $this->fromSorted($records, $query);
    }

    /** A storage adapter may pass a prefiltered page with one extra lookahead row. */
    public function fromSorted(array $records, HistoryQuery $query): HistoryPage
    {
        $more = count($records) > $query->limit;
        $records = array_slice($records, 0, $query->limit);
        $last = $records === [] ? null : $records[array_key_last($records)];

        return new HistoryPage($records, $more ? new HistoryCursor($last['timestamp'], $last['sequence']) : null);
    }
}
