<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Storage;

/** Optional read projection for stores that can filter transfer documents before hydration. */
interface PendingTopUpSource
{
    /**
     * Reject transfers with missing or unknown status or direction.
     * @return iterable<array{asset_id: string, units: int}> One exact amount per pending top-up.
     */
    public function pendingTopUpAmounts(): iterable;
}
