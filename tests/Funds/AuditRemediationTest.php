<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Funds;

use DomainException;
use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Funds\EngineReference;
use P5ych0\GamePlayer\Funds\MatchSettlement;
use P5ych0\GamePlayer\Funds\JournalEntry;
use P5ych0\GamePlayer\Funds\Payout;
use P5ych0\GamePlayer\History\BalanceHistory;
use P5ych0\GamePlayer\History\HistoryQuery;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Profile\PlayerContext;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\TestCase;

final class AuditRemediationTest extends TestCase
{
    public function testItem9ReversedPayoutOrderReplaysReceiptWithoutWrites(): void
    {
        $s = new PlayerScenario();
        $payouts = [];
        foreach ([$s->alice, $s->bob] as $i => $player) {
            $s->credit($player);
            $r = $s->request($player, 'seat-' . $i, 600);
            $s->reserves->reserve($r);
            $s->reserves->activate($r, 'match');
            $payouts[] = new Payout($r->id, $player, $r->participation, $r->amount, new Amount($s->chip, [800, 400][$i]));
        }
        $first = new MatchSettlement($r->engine, 'match', 'finished', $s->clock->now(), $payouts);
        $receipt = $s->settlements->settle($first)->toArray();
        $before = $s->store->scan(RecordKind::Journal);
        $retry = new MatchSettlement($r->engine, 'match', 'finished', $s->clock->now(), array_reverse($payouts));
        self::assertSame($receipt, $s->settlements->settle($retry)->toArray());
        self::assertSame($before, $s->store->scan(RecordKind::Journal));
        foreach ([new MatchSettlement($r->engine, 'match', 'cancelled', $first->completedAt, $payouts),
            new MatchSettlement($r->engine, 'match', 'finished', $first->completedAt + 1, $payouts),
            new MatchSettlement(new EngineReference('cards', 'another'), 'match', 'finished', $first->completedAt, $payouts)] as $conflict) {
            try {
                $s->settlements->settle($conflict);
                self::fail('Changed settlement terms accepted.');
            } catch (DomainException) {
                self::assertSame($before, $s->store->scan(RecordKind::Journal));
            }
        }
    }

    public function testItem11CorrectionIdentifiesOriginalAndNormalMovementHasNull(): void
    {
        $s = new PlayerScenario();
        $s->credit($s->alice);
        $first = $s->store->scan(RecordKind::Journal)['fixture-' . $s->alice->value]['entry'];
        $first['id'] = 'second-deposit';
        $s->book->post(JournalEntry::fromArray($first));
        $original = new OperationId('second-deposit');
        $correction = new OperationId('correction');
        $s->book->compensate($original, $correction, $s->clock->now());
        $s->book->compensate($original, $correction, $s->clock->now());
        $reader = new BalanceHistory($s->store);
        $actor = new PlayerContext($s->alice, 'test-controller');
        $page = $reader->page($actor, $s->alice, new HistoryQuery(limit: 2));
        self::assertCount(2, $page->items);
        foreach ($page->items as $row) {
            self::assertArrayHasKey('correction_of', $row);
            self::assertNull($row['correction_of']);
        }
        $next = $reader->page($actor, $s->alice, new HistoryQuery(limit: 2, after: $page->next));
        self::assertCount(1, $next->items);
        self::assertSame($original->value, $next->items[0]['correction_of']);
        self::assertSame(3000, $s->accounts->balance($s->alice, $s->chip)->available->units);
    }
}
