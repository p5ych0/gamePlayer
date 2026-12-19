<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Funds;

use DomainException;
use Fiber;
use P5ych0\GamePlayer\Funds\EngineReference;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Funds\MatchSettlement;
use P5ych0\GamePlayer\Funds\Payout;
use P5ych0\GamePlayer\Funds\PlayRequest;
use P5ych0\GamePlayer\Funds\Reservation;
use P5ych0\GamePlayer\Funds\ReservationState;
use P5ych0\GamePlayer\Funds\ReserveRepository;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MatchInstanceBindingTest extends TestCase
{
    public function testAnotherInstanceCannotActivateAgainstTheSameEngineMatch(): void
    {
        $s = new PlayerScenario();
        $s->credit($s->alice);
        $s->credit($s->bob);
        $first = $s->request($s->alice, 'seat-a', 1200, 'table-a');
        $second = $s->request($s->bob, 'seat-b', 1200, 'table-b');
        $s->reserves->reserve($first);
        $s->reserves->reserve($second);
        $s->reserves->activate($first, 'same-match');
        $repository = new ReserveRepository($s->store);
        $journal = $s->store->scan(RecordKind::Journal);

        try {
            $s->reserves->activate($second, 'same-match');
            self::fail('A second table was allowed to join a match already bound to the first table.');
        } catch (DomainException) {
            self::assertSame(ReservationState::Active, $repository->get($first->id)->state);
            self::assertSame(ReservationState::Held, $repository->get($second->id)->state);
            self::assertNull($repository->get($second->id)->matchId);
            self::assertSame($journal, $s->store->scan(RecordKind::Journal));
        }

        $payout = new Payout($first->id, $first->player, $first->participation, $first->amount, $first->amount);
        $plan = new MatchSettlement($first->engine, 'same-match', 'finished', $s->clock->now(), [$payout]);
        $receipt = $s->settlements->settle($plan);
        self::assertSame($receipt->toArray(), $s->settlements->settle($plan)->toArray());
        self::assertSame(ReservationState::Settled, $repository->get($first->id)->state);
        self::assertSame(3000, $s->accounts->balance($s->alice, $s->chip)->available->units);
        self::assertSame(1200, $s->accounts->balance($s->bob, $s->chip)->reservedForPlay->units);
        $s->reserves->release($second->id);
        self::assertSame(3000, $s->accounts->balance($s->bob, $s->chip)->available->units);
        (new LedgerAudit($s->store))->verify();
    }

    public function testUncommittedActivationIsIsolatedAndRollbackReleasesTheMatch(): void
    {
        $s = new PlayerScenario();
        $s->credit($s->alice);
        $s->credit($s->bob);
        $first = $s->request($s->alice, 'seat-a', instance: 'instance-a');
        $second = $s->request($s->bob, 'seat-b', instance: 'instance-b');
        $s->reserves->reserve($first);
        $s->reserves->reserve($second);
        $before = $s->store->scan(RecordKind::Reserve);
        $competing = new Fiber(fn (): Reservation => $s->reserves->activate($second, 'match'));
        try {
            $s->store->run(function () use ($s, $first, $competing): void {
                $s->reserves->activate($first, 'match');
                try {
                    $competing->start();
                    self::fail('A second owner entered an unfinished transaction.');
                } catch (DomainException) {
                    self::assertTrue($competing->isTerminated());
                }
                throw new RuntimeException('Abort match creation.');
            });
            self::fail('The simulated failure was swallowed.');
        } catch (RuntimeException $error) {
            self::assertSame('Abort match creation.', $error->getMessage());
        }
        self::assertSame($before, $s->store->scan(RecordKind::Reserve));
        self::assertSame(ReservationState::Active, $s->reserves->activate($second, 'match')->state);
        self::assertSame(ReservationState::Active, $s->reserves->activate($first, 'other-match')->state);
        (new LedgerAudit($s->store))->verify();
    }

    public function testDifferentEnginesCanReuseALocalMatchId(): void
    {
        $s = new PlayerScenario();
        $s->credit($s->alice);
        $s->credit($s->bob);
        $first = $s->request($s->alice, 'seat-a');
        $other = $s->request($s->bob, 'seat-b');
        $second = new PlayRequest($other->id, $other->player, new EngineReference('another', 'instance-b'),
            $other->participation, $other->seatId, $other->amount, $other->expiresAt);
        foreach ([$first, $second] as $request) {
            $s->reserves->reserve($request);
            self::assertSame(ReservationState::Active, $s->reserves->activate($request, 'match')->state);
        }
        foreach ([$first, $second] as $request) {
            $payout = new Payout($request->id, $request->player, $request->participation, $request->amount, $request->amount);
            $s->settlements->settle(new MatchSettlement($request->engine, 'match', 'finished', $s->clock->now(), [$payout]));
            self::assertSame(3000, $s->accounts->balance($request->player, $s->chip)->available->units);
        }
        (new LedgerAudit($s->store))->verify();
    }
}
