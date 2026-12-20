<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Funds;

use Closure;
use DomainException;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Storage\OrderedJournalSource;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\TestCase;

final class OrderedJournalTest extends TestCase
{
    public function testStreamingChecksOrderWithoutFallingBackToAnUnboundedScan(): void
    {
        $s = new PlayerScenario();
        $s->credit($s->alice);
        $s->credit($s->bob);
        $entries = $s->store->scan(RecordKind::Journal);
        uasort($entries, static fn (array $a, array $b): int => $a['sequence'] <=> $b['sequence']);
        $store = $this->createStubForIntersectionOfInterfaces([PlayerStore::class, OrderedJournalSource::class]);
        $store->method('readSnapshot')->willReturnCallback(static fn (Closure $work): mixed => $work());
        $store->method('orderedJournal')->willReturn($entries, array_reverse($entries, true));
        $store->method('scan')->willReturnCallback(static function (RecordKind $kind) use ($s): array {
            self::assertNotSame(RecordKind::Journal, $kind);

            return $s->store->scan($kind);
        });
        $audit = new LedgerAudit($store);
        $audit->verify();
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Expected a unique positive journal sequence.');
        $audit->verify();
    }
}
