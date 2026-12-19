<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\History;

final readonly class HistoryPager
{
    public function page(array $records, HistoryQuery $query): HistoryPage
    {
        $records = array_values(array_filter($records, $query->matches(...)));
        usort($records, static fn (array $left, array $right): int =>
            [$left['timestamp'], $left['sequence']] <=> [$right['timestamp'], $right['sequence']]);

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
