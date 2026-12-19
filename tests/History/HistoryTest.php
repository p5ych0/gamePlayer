<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\History;

use DomainException;
use P5ych0\GamePlayer\Funds\EngineReference;
use P5ych0\GamePlayer\Funds\ReservationState;
use P5ych0\GamePlayer\Funds\ReserveRepository;
use P5ych0\GamePlayer\History\BalanceHistory;
use P5ych0\GamePlayer\History\GameFinish;
use P5ych0\GamePlayer\History\GameHistory;
use P5ych0\GamePlayer\History\GameScore;
use P5ych0\GamePlayer\History\GameStart;
use P5ych0\GamePlayer\History\HistoryQuery;
use P5ych0\GamePlayer\Identity\ParticipationId;
use P5ych0\GamePlayer\Profile\PlayerContext;
use P5ych0\GamePlayer\Profile\ProfileViews;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\TestCase;

final class HistoryTest extends TestCase
{
    public function testBalancePaginationKeepsSameTimestampRowsAndEnforcesOwnerAccess(): void
    {
        $scenario = new PlayerScenario();
        $scenario->credit($scenario->alice);
        $scenario->credit($scenario->bob);
        $request = $scenario->request($scenario->alice, 'seat');
        $scenario->reserves->reserve($request);
        $scenario->reserves->release($request->id);
        $history = new BalanceHistory($scenario->store);
        $actor = new PlayerContext($scenario->alice, 'controller');
        $first = $history->page($actor, $scenario->alice, new HistoryQuery(limit: 1));
        $second = $history->page($actor, $scenario->alice, new HistoryQuery(limit: 1, after: $first->next));
        $third = $history->page($actor, $scenario->alice, new HistoryQuery(limit: 1, after: $second->next));
        self::assertSame(['top-up', 'reserve', 'release'], [$first->items[0]['type'], $second->items[0]['type'], $third->items[0]['type']]);
        self::assertNull($third->next);
        self::assertSame($first->items[0]['timestamp'], $third->items[0]['timestamp']);
        self::assertGreaterThan($first->items[0]['sequence'], $second->items[0]['sequence']);
        self::assertSame(3000, $third->items[0]['balance']['available']);
        self::assertCount(1, $history->page($actor, $scenario->alice, new HistoryQuery(type: 'reserve', engineId: 'cards'))->items);
        $this->expectException(DomainException::class);
        $history->page($actor, $scenario->bob);
    }

    public function testFreeMatchesKeepExactPointsWithoutWalletsAndCompleteIdempotently(): void
    {
        $scenario = new PlayerScenario();
        $history = new GameHistory($scenario->store);
        foreach ([1, 2, 3] as $index) {
            $start = new GameStart(new EngineReference('custom', 'instance-' . $index), 'match-' . $index, 'free-game',
                $scenario->alice, new ParticipationId('participation-' . $index), $scenario->clock->now());
            $finish = new GameFinish($scenario->clock->now(), 'complete', scores: [new GameScore('session', 'points', -50, 3)]);
            $history->start($start);
            $history->start($start);
            $history->finish($start, $finish);
            $history->finish($start, $finish);
        }
        $actor = new PlayerContext($scenario->alice, 'controller');
        $first = $history->page($actor, $scenario->alice, new HistoryQuery(profile: 'free-game', limit: 2));
        $last = $history->page($actor, $scenario->alice, new HistoryQuery(profile: 'free-game', limit: 2, after: $first->next));
        self::assertSame(['match-1', 'match-2', 'match-3'], array_column([...$first->items, ...$last->items], 'match_id'));
        self::assertNull($last->next);
        self::assertSame(-50, $last->items[0]['scores'][0]['numerator']);
        self::assertSame(3, $last->items[0]['scores'][0]['denominator']);
        self::assertNull($last->items[0]['buy_in']);
        self::assertSame([], (new BalanceHistory($scenario->store))->page($actor, $scenario->alice)->items);
    }

    public function testPublicProfilesContainNoWalletOrHistoryAndPrivateViewsRequireOwnership(): void
    {
        $scenario = new PlayerScenario();
        $scenario->credit($scenario->alice);
        $views = new ProfileViews($scenario->profiles, $scenario->accounts);
        self::assertSame(['id', 'display_name', 'status'], array_keys($views->public($scenario->alice)->toArray()));
        $actor = new PlayerContext($scenario->alice, 'controller');
        self::assertSame(3000, $views->private($actor, $scenario->alice, ['CHIP'])->balances[0]->available->units);
        $this->expectException(DomainException::class);
        $views->private($actor, $scenario->bob, ['CHIP']);
    }

    public function testFreeHistoryCannotShareAMatchWithAnotherInstanceEvenForAnotherPlayer(): void
    {
        $s = new PlayerScenario();
        $history = new GameHistory($s->store);
        $now = $s->clock->now();
        $first = new EngineReference('cards', 'first');
        $history->start(new GameStart($first, 'match', 'free', $s->alice, new ParticipationId('a'), $now));
        $s->credit($s->bob);
        $other = $s->request($s->bob, 'seat-b', instance: 'second');
        $s->reserves->reserve($other);
        try {
            $history->start(new GameStart($other->engine, 'match', 'free', $s->bob, $other->participation, $now));
            self::fail('History mixed different instances under the same match.');
        } catch (DomainException) {
            self::assertCount(1, $s->store->scan(RecordKind::Game));
        }
        try {
            $s->reserves->activate($other, 'match');
            self::fail('A different instance activated a hold for an existing match.');
        } catch (DomainException) {
            self::assertSame(ReservationState::Held, (new ReserveRepository($s->store))->get($other->id)->state);
        }
        $history->start(new GameStart($first, 'match', 'free', $s->bob, new ParticipationId('b'), $now));
        self::assertCount(2, $s->store->scan(RecordKind::Game));
    }
}
