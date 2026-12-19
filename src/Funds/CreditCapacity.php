<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use DomainException;
use InvalidArgumentException;
use OverflowException;
use P5ych0\GamePlayer\Storage\PendingTopUpSource;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Transfer\Direction;
use P5ych0\GamePlayer\Transfer\TransferStatus;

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

    /** The caller supplies journal-derived accounts from the same read snapshot. */
    public function verify(array $accounts): void
    {
        $totals = [];
        try {
            foreach ($this->promises() as $data) {
                if (!is_array($data)) {
                    throw new DomainException('Expected an exact pending credit amount.');
                }
                $amount = Amount::fromArray($data)->positive();
                $asset = $amount->asset->value;
                $totals[$asset] = IntegerMath::add($totals[$asset] ?? 0, $amount->units);
            }
            foreach ($accounts as $account) {
                if ($account['player_id'] === null) {
                    $this->check($account['control'], $totals[$account['asset_id']] ?? 0);
                }
            }
        } catch (OverflowException | InvalidArgumentException $error) {
            throw new DomainException('Invalid pending credit or asset issuance during reconciliation.', previous: $error);
        }

        foreach ($this->store->scan(RecordKind::Capacity) as $asset => $record) {
            if ($record !== ['pending' => $totals[$asset] ?? 0]) {
                throw new DomainException('Promised credit differs from pending top-ups for asset ' . $asset . '.');
            }
            unset($totals[$asset]);
        }
        if ($totals !== []) {
            throw new DomainException('Missing promised credit for asset ' . array_key_first($totals) . '.');
        }
    }

    private function promises(): iterable
    {
        if ($this->store instanceof PendingTopUpSource) {
            yield from $this->store->pendingTopUpAmounts();

            return;
        }
        foreach ($this->store->scan(RecordKind::Transfer) as $record) {
            $status = $record['status'] ?? null;
            $direction = $record['direction'] ?? null;
            if (!is_string($status) || !is_string($direction)
                || TransferStatus::tryFrom($status) === null || Direction::tryFrom($direction) === null) {
                throw new DomainException('Cannot classify transfer for pending credit reconciliation.');
            }
            if ($status === TransferStatus::Pending->value && $direction === Direction::TopUp->value) {
                yield $record['request']['amount'] ?? [];
            }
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
