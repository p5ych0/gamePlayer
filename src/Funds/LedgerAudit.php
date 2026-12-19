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
        $entries = array_values($this->store->scan(RecordKind::Journal));
        usort($entries, static fn (array $left, array $right): int => $left['sequence'] <=> $right['sequence']);
        $projection = new LedgerProjection();
        $accounts = [];
        foreach ($entries as $record) {
            $entry = JournalEntry::fromArray($record['entry']);
            if ($record['fingerprint'] !== $entry->fingerprint()) {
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
