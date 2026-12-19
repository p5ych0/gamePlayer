<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Funds;

use DomainException;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\TestCase;

final class AuditSnapshotTest extends TestCase
{
    public function testMemorySnapshotRejectsWritesAndRestoresNormalUseAfterFailure(): void
    {
        $s = new PlayerScenario();
        $s->credit($s->alice);
        try {
            $s->store->readSnapshot(fn (): mixed => $s->credit($s->bob));
            self::fail('Snapshot allowed a write.');
        } catch (DomainException) {
            self::assertCount(1, $s->store->scan(RecordKind::Journal));
        }
        (new LedgerAudit($s->store))->verify();
        $s->credit($s->bob);
        (new LedgerAudit($s->store))->verify();
        self::assertCount(2, $s->store->scan(RecordKind::Journal));
    }

    public function testMemoryAuditDetectsActualMismatch(): void
    {
        $s = new PlayerScenario();
        $s->credit($s->alice);
        $s->store->run(function () use ($s): void {
            foreach ($s->store->scan(RecordKind::Account) as $key => $row) {
                if ($row['player_id'] !== null) {
                    $row['available'] = 1;
                    $s->store->replace(RecordKind::Account, $key, $row);
                }
            }
        });
        $this->expectExceptionMessage('Balance projection differs');
        (new LedgerAudit($s->store))->verify();
    }
}
