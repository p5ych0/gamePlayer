<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use DomainException;
use OverflowException;
use P5ych0\GamePlayer\Storage\OrderedJournalSource;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;

final readonly class LedgerAudit
{
    public function __construct(private PlayerStore $store)
    {
    }

    public function rebuild(): array
    {
        $entries = [];
        foreach ($this->store->scan(RecordKind::Journal) as $key => $record) {
            $sequence = $this->sequence($key, $record);
            if (isset($entries[$sequence])) {
                throw new DomainException('Expected a unique positive journal sequence.');
            }
            $entries[$sequence] = $record;
        }
        ksort($entries);
        return $this->project($entries);
    }

    private function stream(OrderedJournalSource $source): iterable
    {
        $previous = 0;
        foreach ($source->orderedJournal() as $key => $record) {
            $sequence = $this->sequence($key, $record);
            if ($sequence <= $previous) {
                throw new DomainException('Expected a unique positive journal sequence.');
            }
            $previous = $sequence;
            yield $record;
        }
    }

    private function sequence(int|string $key, array $record): int
    {
        // Storage keys are unique. PHP can convert canonical decimal keys to integers.
        if (($record['entry']['id'] ?? null) !== (string) $key) {
            throw new DomainException('Journal entry ID differs from its storage key.');
        }
        $sequence = $record['sequence'] ?? null;
        if (!is_int($sequence) || $sequence < 1) {
            throw new DomainException('Expected a unique positive journal sequence.');
        }

        return $sequence;
    }

    private function project(iterable $entries): array
    {
        $projection = new LedgerProjection();
        $accounts = [];
        foreach ($entries as $record) {
            $entry = JournalEntry::fromArray($record['entry']);
            if (($record['fingerprint'] ?? null) !== $entry->fingerprint()) {
                throw new DomainException('Journal integrity check failed.');
            }
            $projection->applyInPlace($accounts, $entry);
        }
        ksort($accounts);

        return $accounts;
    }

    public function verify(): void
    {
        $this->store->readSnapshot(function (): void {
            try {
                $expected = $this->store instanceof OrderedJournalSource
                    ? $this->project($this->stream($this->store))
                    : $this->rebuild();
            } catch (OverflowException $error) {
                throw new DomainException('Journal exceeds account capacity during reconciliation.', previous: $error);
            }
            $actual = $this->store->scan(RecordKind::Account);
            ksort($actual);
            if ($expected !== $actual) {
                throw new DomainException('Balance projection differs from the immutable journal.');
            }
            unset($actual);
            (new CreditCapacity($this->store))->verify($expected);
        });
    }
}
