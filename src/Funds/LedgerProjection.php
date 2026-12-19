<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use DomainException;

final readonly class LedgerProjection
{
    public function initial(LedgerLine $line, AssetId $asset): array
    {
        return ['player_id' => $line->player?->value, 'asset_id' => $asset->value,
            'available' => 0, 'reserved_play' => 0, 'reserved_withdrawal' => 0, 'control' => 0];
    }

    public function apply(array $accounts, JournalEntry $entry): array
    {
        $this->applyInPlace($accounts, $entry);

        return $accounts;
    }

    /** Rebuild owns this array exclusively; mutate only after validating the complete posting. */
    public function applyInPlace(array &$accounts, JournalEntry $entry): void
    {
        $touched = [];
        foreach ($entry->lines as $line) {
            $key = $line->accountKey($entry->asset);
            $row = $touched[$key] ?? $accounts[$key] ?? $this->initial($line, $entry->asset);
            if ($row['player_id'] !== $line->player?->value || $row['asset_id'] !== $entry->asset->value) {
                throw new DomainException('A journal line targets another account.');
            }
            $row[$line->bucket->value] = IntegerMath::add($row[$line->bucket->value], $line->delta);
            $touched[$key] = $row;
        }
        foreach ($touched as $row) {
            if ($row['available'] < 0 || $row['reserved_play'] < 0 || $row['reserved_withdrawal'] < 0) {
                throw new DomainException('Insufficient available or reserved funds.');
            }
            new Balance($entry->asset, $row['available'], $row['reserved_play'], $row['reserved_withdrawal']);
        }
        foreach ($touched as $key => $row) {
            $accounts[$key] = $row;
        }
    }

    public function changes(array $before, array $after, JournalEntry $entry): array
    {
        $changes = [];
        foreach ($entry->lines as $line) {
            if ($line->player === null) {
                continue;
            }
            $id = $line->player->value;
            $key = $line->accountKey($entry->asset);
            $old = $before[$key] ?? $this->initial($line, $entry->asset);
            $current = $after[$key];
            $deltas = [];
            foreach (['available', 'reserved_play', 'reserved_withdrawal'] as $bucket) {
                $deltas[$bucket] = $current[$bucket] - $old[$bucket];
            }
            $units = $entry->type === 'settlement' ? $deltas['available'] : max(array_map('abs', $deltas));
            $changes[$id] = ['player_id' => $id, 'amount' => (new Amount($entry->asset, $units))->toArray(), 'deltas' => $deltas,
                'balance' => (new Balance($entry->asset, $current['available'], $current['reserved_play'], $current['reserved_withdrawal']))->toArray()];
        }

        return $changes;
    }
}
