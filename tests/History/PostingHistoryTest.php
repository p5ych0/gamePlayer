<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\History;

use P5ych0\GamePlayer\Funds\Bucket;
use P5ych0\GamePlayer\Funds\JournalEntry;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Funds\LedgerLine;
use P5ych0\GamePlayer\History\BalanceHistory;
use P5ych0\GamePlayer\History\HistoryQuery;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Profile\PlayerContext;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\TestCase;

final class PostingHistoryTest extends TestCase
{
    public function testLateReversalKeepsItsActualTimestampAndFollowsTheCursorEvenWhenTheClockRegresses(): void
    {
        $s = new PlayerScenario();
        $s->credit($s->alice);
        $time = $s->clock->now();
        $actor = new PlayerContext($s->alice, 'device');
        $history = new BalanceHistory($s->store);
        $entry = new JournalEntry(new OperationId('deposit'), $s->chip, 'top-up', $time + 2, [
            new LedgerLine(null, Bucket::Control, -10),
            new LedgerLine($s->alice, Bucket::Available, 10),
        ]);
        $s->book->post($entry);
        $before = $history->page($actor, $s->alice, new HistoryQuery(limit: 1));
        self::assertNotNull($before->next);
        $reversal = new OperationId('reversal');
        $receipt = $s->book->compensate($entry->id, $reversal, $time - 1);
        self::assertSame($receipt->toArray(), $s->book->compensate($entry->id, $reversal, $time + 5)->toArray());
        $next = $history->page($actor, $s->alice, new HistoryQuery(after: $before->next));
        self::assertSame(['deposit', 'reversal'], array_column($next->items, 'entry_id'));
        self::assertSame([$time + 2, $time - 1], array_column($next->items, 'timestamp'));
        self::assertSame(3000, $next->items[1]['balance']['available']);
        self::assertNull($next->next);
        $window = $history->page($actor, $s->alice, new HistoryQuery($time - 1, $time - 1));
        self::assertSame([$next->items[1]], $window->items);
        (new LedgerAudit($s->store))->verify();
    }
}
