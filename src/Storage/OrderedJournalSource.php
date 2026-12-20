<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Storage;

/** Optional streaming access for reconciliation inside a store-owned read snapshot. */
interface OrderedJournalSource
{
    /** @return iterable<string, array> Unique storage keys with records in ascending sequence order. */
    public function orderedJournal(): iterable;
}
