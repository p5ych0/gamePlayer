<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\History;

use DomainException;
use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Funds\EngineReference;
use P5ych0\GamePlayer\Funds\MatchSettlement;
use P5ych0\GamePlayer\Funds\Payout;
use P5ych0\GamePlayer\History\GameFinish;
use P5ych0\GamePlayer\History\GameHistory;
use P5ych0\GamePlayer\History\GameStart;
use P5ych0\GamePlayer\History\HistoryQuery;
use P5ych0\GamePlayer\Identity\ParticipationId;
use P5ych0\GamePlayer\Profile\PlayerContext;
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
}
