<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use DomainException;
use OutOfBoundsException;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Profile\ProfileRepository;
use P5ych0\GamePlayer\Profile\ProfileStatus;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Storage\UniqueClaim;

final readonly class MoneyBook
{
    public function __construct(private PlayerStore $store, private Assets $assets = new Assets(),
        private LedgerProjection $projection = new LedgerProjection())
    {
    }

    public function post(JournalEntry $entry): LedgerReceipt
    {
        if ($entry->type === 'correction' || array_key_exists('correction_of', $entry->correlations)) {
            throw new DomainException('Use compensate to reverse an original posting.');
        }

        return $this->record($entry);
    }

    private function record(JournalEntry $entry, ?OperationId $original = null): LedgerReceipt
    {
        $this->assets->require($entry->asset);

        return $this->store->transaction()->run(function () use ($entry, $original): LedgerReceipt {
            $keys = array_values(array_unique(array_map(static fn (LedgerLine $line): string => $line->accountKey($entry->asset), $entry->lines)));
            sort($keys, SORT_STRING);
            $this->store->lock(RecordKind::Account, $keys);
            // Different assets share an owner's cursor. Publish their sequences in commit order.
            $owners = [];
            foreach ($entry->lines as $line) {
                if ($line->player !== null) {
                    $owners[] = $line->player->value;
                }
            }
            sort($owners, SORT_STRING);
            $this->store->lock(RecordKind::Profile, array_unique($owners));
            if ($original !== null) {
                (new UniqueClaim($this->store))->claim('journal-reversal', [$original->value], $entry->fingerprint());
            }
            $this->store->lock(RecordKind::Journal, [$entry->id->value]);
            $saved = $this->store->read(RecordKind::Journal, $entry->id->value);
            if ($saved !== null) {
                if ($saved['fingerprint'] !== $entry->fingerprint()) {
                    throw new DomainException('The journal operation ID was reused with different terms.');
                }

                return new LedgerReceipt($entry->id, $saved['sequence'], $saved['entry']['timestamp']);
            }

            return $this->commit($entry);
        });
    }

    private function commit(JournalEntry $entry): LedgerReceipt
    {
        $before = [];
        foreach ($entry->lines as $line) {
            if ($line->player !== null && (new ProfileRepository($this->store))->get($line->player)->status === ProfileStatus::Closed) {
                throw new DomainException('A closed account cannot receive new postings.');
            }
            $key = $line->accountKey($entry->asset);
            $row = $this->store->read(RecordKind::Account, $key);
            if ($row !== null) {
                $before[$key] = $row;
            }
        }
        $after = $this->projection->apply($before, $entry);
        (new CreditCapacity($this->store))->checkPosting($entry->asset, $after);
        foreach ($after as $key => $row) {
            if (isset($before[$key])) {
                $this->store->replace(RecordKind::Account, $key, $row);
            } else {
                $this->store->insert(RecordKind::Account, $key, $row);
            }
        }
        $sequence = $this->store->nextSequence();
        $this->store->insert(RecordKind::Journal, $entry->id->value, ['sequence' => $sequence, 'entry' => $entry->toArray(),
            'fingerprint' => $entry->fingerprint(), 'changes' => $this->projection->changes($before, $after, $entry)]);

        return new LedgerReceipt($entry->id, $sequence, $entry->timestamp);
    }

    public function compensate(OperationId $original, OperationId $correction, int $timestamp): LedgerReceipt
    {
        $saved = $this->store->read(RecordKind::Journal, $original->value) ?? throw new OutOfBoundsException('Unknown original posting.');
        $entry = JournalEntry::fromArray($saved['entry']);
        $lines = [];
        foreach ($entry->lines as $line) {
            if (!in_array($line->bucket, [Bucket::Available, Bucket::Control], true)) {
                throw new DomainException('Reserved funds must be corrected through their lifecycle, not a journal reversal.');
            }
            $lines[] = new LedgerLine($line->player, $line->bucket, -$line->delta);
        }

        $reversal = new JournalEntry($correction, $entry->asset, 'correction', $timestamp, $lines, ['correction_of' => $original->value]);

        return $this->record($reversal, $original);
    }
}
