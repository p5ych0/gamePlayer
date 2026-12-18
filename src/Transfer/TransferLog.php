<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Runtime\Clock;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;

final readonly class TransferLog
{
    public function __construct(private PlayerStore $store, private Clock $clock)
    {
    }

    public function append(OperationId $operation, string $event, array $data = [], bool $reconciliation = false): void
    {
        $sequence = $this->store->nextSequence();
        $kind = $reconciliation ? RecordKind::Reconciliation : RecordKind::OperationLog;
        $this->store->insert($kind, (string) $sequence, ['operation_id' => $operation->value, 'sequence' => $sequence,
            'timestamp' => $this->clock->now(), 'event' => $event, 'data' => $data]);
    }
}
