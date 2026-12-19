<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use DomainException;
use OverflowException;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;

/** Asset-wide headroom preserves every possible redistribution of issued funds. */
final readonly class CreditCapacity
{
    public function __construct(private PlayerStore $store)
    {
    }

    /** Caller holds the asset control-account lock throughout the transaction. */
    public function reserve(Amount $amount): void
    {
        $pending = IntegerMath::add($this->pending($amount->asset), $amount->units);
        $key = (new AccountKey(null, $amount->asset))->value;
        $control = $this->store->read(RecordKind::Account, $key)['control'] ?? 0;
        $this->check($control, $pending);
        $this->save($amount->asset, $pending);
    }

    /** Release atomically with a terminal result; posting failure rolls this back. */
    public function release(Amount $amount): void
    {
        $pending = $this->pending($amount->asset);
        if ($pending < $amount->units) {
            throw new DomainException('Missing promised top-up capacity.');
        }
        $this->save($amount->asset, $pending - $amount->units);
    }

    public function checkPosting(AssetId $asset, array $accounts): void
    {
        $control = $accounts[(new AccountKey(null, $asset))->value] ?? null;
        if ($control !== null) {
            $this->check($control['control'], $this->pending($asset));
        }
    }

    private function check(int $control, int $pending): void
    {
        // MAX+1 issuance fits negative control but cannot be redistributed to one owner.
        if ($control > 0 || $control < -PHP_INT_MAX || $pending > PHP_INT_MAX + $control) {
            throw new OverflowException('Asset issuance and promised credits exceed integer capacity.');
        }
    }

    private function pending(AssetId $asset): int
    {
        return $this->store->read(RecordKind::Capacity, $asset->value)['pending'] ?? 0;
    }

    private function save(AssetId $asset, int $pending): void
    {
        $data = ['pending' => $pending];
        if ($this->store->read(RecordKind::Capacity, $asset->value) === null) {
            $this->store->insert(RecordKind::Capacity, $asset->value, $data);
        } else {
            $this->store->replace(RecordKind::Capacity, $asset->value, $data);
        }
    }
}
