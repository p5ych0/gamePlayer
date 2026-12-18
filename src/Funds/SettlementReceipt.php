<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use P5ych0\GamePlayer\Support\ScalarData;

final readonly class SettlementReceipt
{
    public array $ledgerEntries;

    public function __construct(public string $engineId, public string $matchId, array $ledgerEntries)
    {
        $this->ledgerEntries = ScalarData::copy($ledgerEntries);
    }

    public function toArray(): array
    {
        return ['engine_id' => $this->engineId, 'match_id' => $this->matchId, 'ledger_entries' => $this->ledgerEntries];
    }
}
