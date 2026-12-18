<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use P5ych0\GamePlayer\Identity\OperationId;

final readonly class LedgerReceipt
{
    public function __construct(public OperationId $entryId, public int $sequence, public int $timestamp)
    {
    }

    public function toArray(): array
    {
        return ['entry_id' => $this->entryId->value, 'sequence' => $this->sequence, 'timestamp' => $this->timestamp];
    }
}
