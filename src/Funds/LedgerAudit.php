<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use DomainException;
use OverflowException;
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
            // Storage keys are unique. Matching each ID to its key also rules out duplicate IDs.
            // PHP converts canonical decimal string keys to integers.
            if (($record['entry']['id'] ?? null) !== (string) $key) {
                throw new DomainException('Journal entry ID differs from its storage key.');
            }
            $sequence = $record['sequence'] ?? null;
            if (!is_int($sequence) || $sequence < 1 || isset($entries[$sequence])) {
                throw new DomainException('Expected a unique positive journal sequence.');
            }
            $entries[$sequence] = $record;
        }
        ksort($entries);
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
                $expected = $this->rebuild();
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
