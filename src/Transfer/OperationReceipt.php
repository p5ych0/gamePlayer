<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Support\ScalarData;

final readonly class OperationReceipt
{
    public array $ledgerEntries;

    public function __construct(public OperationId $id, public TransferStatus $status, array $ledgerEntries = [])
    {
        $this->ledgerEntries = ScalarData::copy($ledgerEntries);
    }

    public function toArray(): array
    {
        return ['operation_id' => $this->id->value, 'status' => $this->status->value, 'ledger_entries' => $this->ledgerEntries];
    }
}
