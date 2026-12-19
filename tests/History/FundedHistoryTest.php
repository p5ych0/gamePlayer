<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\History;

use DomainException;
use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Funds\EngineReference;
use P5ych0\GamePlayer\Funds\MatchSettlement;
use P5ych0\GamePlayer\Funds\Payout;
use P5ych0\GamePlayer\Funds\PlayRequest;
use P5ych0\GamePlayer\History\BalanceHistory;
use P5ych0\GamePlayer\History\GameFinish;
use P5ych0\GamePlayer\History\GameHistory;
use P5ych0\GamePlayer\History\GameStart;
use P5ych0\GamePlayer\History\HistoryQuery;
use P5ych0\GamePlayer\Identity\ParticipationId;
use P5ych0\GamePlayer\Profile\PlayerContext;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\TestCase;

final class FundedHistoryTest extends TestCase
{
    private function match(): array
    {
        $scenario = new PlayerScenario();
        $history = new GameHistory($scenario->store);
        $starts = $payouts = [];
        foreach ([$scenario->alice, $scenario->bob] as $index => $player) {
            $scenario->credit($player);
            $request = $scenario->request($player, 'seat-' . $index);
            $scenario->reserves->reserve($request);
            $scenario->reserves->activate($request, 'match-1');
            $start = new GameStart($request->engine, 'match-1', 'holdem', $player, $request->participation,
                $scenario->clock->now(), $request->amount, 'lobby', 'room', 'item');
            $history->start($start);
            $starts[] = $start;
            $payouts[] = new Payout($request->id, $player, $request->participation, $request->amount, new Amount($scenario->chip, [1480, 920][$index]));
        }

        return [$scenario, $history, $starts, new MatchSettlement($starts[0]->engine, 'match-1', 'finished', $scenario->clock->now(), $payouts)];
    }

    public function testHistoryCompletesWithFinalPayoutNetChangeAndActualJournalReferences(): void
    {
        [$scenario, $history, $starts, $settlement] = $this->match();
        $receipt = $scenario->settlements->settle($settlement);
        foreach ($starts as $index => $start) {
            $history->finish($start, new GameFinish($settlement->completedAt, 'finished',
                returned: $settlement->payouts[$index]->returned, ledgerEntries: array_values($receipt->ledgerEntries)));
        }
        $actor = new PlayerContext($scenario->alice, 'controller');
        $page = $history->page($actor, $scenario->alice, new HistoryQuery(type: 'completed', profile: 'holdem', assetId: 'CHIP'));
        self::assertCount(1, $page->items);
        self::assertSame(280, $page->items[0]['net_units']);
        self::assertSame(1480, $page->items[0]['returned']['units']);
        self::assertSame('room', $page->items[0]['room_id']);
        self::assertSame(array_values($receipt->ledgerEntries), $page->items[0]['ledger_entries']);
        self::assertStringNotContainsString('snapshot', json_encode($page->toArray(), JSON_THROW_ON_ERROR));
        $this->expectException(DomainException::class);
        $history->finish($starts[0], new GameFinish($settlement->completedAt, 'finished', returned: new Amount($scenario->chip, 1481)));
    }

    public function testHistoryCannotClaimAProfitBeforeSettlementOrWithAnotherReturn(): void
    {
        [$scenario, $history, $starts, $settlement] = $this->match();
        try {
            $history->finish($starts[0], new GameFinish($settlement->completedAt, 'finished', returned: $settlement->payouts[0]->returned));
            self::fail('Financial history completed without settlement.');
        } catch (DomainException) {
            self::assertSame([], $history->page(new PlayerContext($scenario->alice, 'controller'), $scenario->alice,
                new HistoryQuery(type: 'completed'))->items);
        }
        $receipt = $scenario->settlements->settle($settlement);
        $this->expectException(DomainException::class);
        $history->finish($starts[0], new GameFinish($settlement->completedAt, 'finished', returned: new Amount($scenario->chip, 1481),
            ledgerEntries: array_values($receipt->ledgerEntries)));
    }

    public function testFundedHistoryNeedsAnActivatedContributionAndFreeHistoryHasNoMoney(): void
    {
        $scenario = new PlayerScenario();
        $history = new GameHistory($scenario->store);
        $start = new GameStart(new EngineReference('cards', 'table-1'), 'match-1', 'holdem', $scenario->alice,
            new ParticipationId('unfunded'), $scenario->clock->now(), new Amount($scenario->chip, 1200));
        $this->expectException(DomainException::class);
        $history->start($start);
    }

    public function testAReleasedReservationAtTheSameTableCannotBeLinkedToThisPayout(): void
    {
        [$scenario, $history, $starts, $settlement] = $this->match();
        $receipt = $scenario->settlements->settle($settlement);
        $start = $starts[0];
        $other = $scenario->request($scenario->alice, 'another');
        $reservation = $scenario->reserves->reserve($other);
        $scenario->reserves->release($other->id);
        $this->expectException(DomainException::class);
        $history->finish($start, new GameFinish($settlement->completedAt, 'finished',
            returned: $settlement->payouts[0]->returned,
            ledgerEntries: [...$reservation->ledgerEntries, ...array_values($receipt->ledgerEntries)]));
    }

    public function testDelayedSettlementKeepsGameTimeAndAcceptsItsOwnReserveAndSettlementOnly(): void
    {
        [$s, $history, $starts, $result] = $this->match();
        $s->clock->timestamp += 30;
        $receipt = $s->settlements->settle($result);
        $journal = $s->store->scan(RecordKind::Journal);
        $s->clock->timestamp += 60;
        self::assertSame($receipt->toArray(), $s->settlements->settle($result)->toArray());
        self::assertSame($journal, $s->store->scan(RecordKind::Journal));
        $actor = new PlayerContext($s->alice, 'device');
        $balances = new BalanceHistory($s->store);
        $rows = $balances->page($actor, $s->alice)->items;
        self::assertSame(['top-up', 'reserve', 'settlement'], array_column($rows, 'type'));
        self::assertSame($result->completedAt + 30, $rows[2]['timestamp']);
        $links = [$rows[1]['entry_id'], $rows[2]['entry_id']];
        $finish = new GameFinish($result->completedAt, 'finished', returned: $result->payouts[0]->returned, ledgerEntries: $links);
        $history->finish($starts[0], $finish);
        $history->finish($starts[0], $finish);
        $game = $history->page($actor, $s->alice)->items[0];
        self::assertSame($links, $game['ledger_entries']);
        self::assertSame(gmdate('Y-m-d\TH:i:s\Z', $result->completedAt), $game['finished_utc']);
    }

    public function testAnotherReservationCannotImpersonateAReusedParticipationIdentifier(): void
    {
        [$s, $history, $starts, $result] = $this->match();
        $receipt = $s->settlements->settle($result);
        $start = $starts[0];
        $next = $s->request($s->alice, 'next');
        $copy = new PlayRequest($next->id, $s->alice, $start->engine, $start->participation, 'next', $next->amount, $next->expiresAt);
        $s->reserves->reserve($copy);
        $other = $s->reserves->activate($copy, 'match-2');
        $this->expectException(DomainException::class);
        $history->finish($start, new GameFinish($result->completedAt, 'finished',
            returned: $result->payouts[0]->returned,
            ledgerEntries: [...$other->ledgerEntries, ...array_values($receipt->ledgerEntries)]));
    }
}
