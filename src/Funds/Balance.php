<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

final readonly class Balance
{
    public Amount $available;
    public Amount $reservedForPlay;
    public Amount $reservedForWithdrawal;

    public function __construct(public AssetId $asset, int $available = 0, int $reservedForPlay = 0, int $reservedForWithdrawal = 0)
    {
        $this->available = new Amount($asset, $available);
        $this->reservedForPlay = new Amount($asset, $reservedForPlay);
        $this->reservedForWithdrawal = new Amount($asset, $reservedForWithdrawal);
        $this->total();
    }

    public function total(): Amount
    {
        return $this->available->plus($this->reservedForPlay)->plus($this->reservedForWithdrawal);
    }

    public function toArray(): array
    {
        return ['asset_id' => $this->asset->value, 'available' => $this->available->units,
            'reserved_play' => $this->reservedForPlay->units, 'reserved_withdrawal' => $this->reservedForWithdrawal->units];
    }
}
