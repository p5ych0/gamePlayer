<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Funds;

use DomainException;
use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Funds\MatchSettlement;
use P5ych0\GamePlayer\Funds\Payout;
use P5ych0\GamePlayer\Funds\ReservationState;
use P5ych0\GamePlayer\Funds\ReserveRepository;
use P5ych0\GamePlayer\Profile\ProfileStatus;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\TestCase;

final class SettlementTest extends TestCase
{
    private function active(): array
    {
        $scenario = new PlayerScenario();
        $requests = [];
        foreach ([$scenario->alice, $scenario->bob] as $index => $player) {
            $scenario->credit($player);
            $request = $scenario->request($player, 'seat-' . $index);
            $scenario->reserves->reserve($request);
            $scenario->reserves->activate($request, 'match-1');
            $requests[] = $request;
        }

        return [$scenario, $requests];
    }

    public function testFinalBalancesAreReturnedOnceEvenAfterTheProfileIsBlocked(): void
    {
        [$scenario, $requests] = $this->active();
        $payouts = [];
        foreach ($requests as $index => $request) {
            $payouts[] = new Payout($request->id, $request->player, $request->participation, $request->amount, new Amount($scenario->chip, [1480, 920][$index]));
        }
        $result = new MatchSettlement($requests[0]->engine, 'match-1', 'finished', $scenario->clock->now(), $payouts);
        $scenario->profiles->changeStatus($scenario->alice, ProfileStatus::Blocked);
        $receipt = $scenario->settlements->settle($result);
        self::assertSame($receipt->toArray(), $scenario->settlements->settle($result)->toArray());
        self::assertSame(3280, $scenario->accounts->balance($scenario->alice, $scenario->chip)->available->units);
        self::assertSame(2720, $scenario->accounts->balance($scenario->bob, $scenario->chip)->available->units);
        self::assertSame(0, $scenario->accounts->balance($scenario->alice, $scenario->chip)->reservedForPlay->units);
        self::assertSame(ReservationState::Settled, (new ReserveRepository($scenario->store))->get($requests[0]->id)->state);
        self::assertCount(5, $scenario->store->scan(RecordKind::Journal));
        (new LedgerAudit($scenario->store))->verify();
        $this->expectException(DomainException::class);
        $scenario->settlements->settle(new MatchSettlement($result->engine, 'match-1', 'cancelled', $result->completedAt, $payouts));
    }

    public function testZeroPayoutIsLegalButOmittingAnActiveParticipantIsNot(): void
    {
        [$scenario, $requests] = $this->active();
        $alice = $requests[0];
        $bob = $requests[1];
        $before = $scenario->store->scan(RecordKind::Account);
        try {
            $scenario->settlements->settle(new MatchSettlement($alice->engine, 'match-1', 'finished', $scenario->clock->now(),
                [new Payout($alice->id, $alice->player, $alice->participation, $alice->amount, $alice->amount)]));
            self::fail('An active reserve was omitted.');
        } catch (DomainException) {
            self::assertSame($before, $scenario->store->scan(RecordKind::Account));
        }
        $scenario->settlements->settle(new MatchSettlement($alice->engine, 'match-1', 'finished', $scenario->clock->now(), [
            new Payout($alice->id, $alice->player, $alice->participation, $alice->amount, new Amount($scenario->chip, 0)),
            new Payout($bob->id, $bob->player, $bob->participation, $bob->amount, new Amount($scenario->chip, 2400)),
        ]));
        self::assertSame(1800, $scenario->accounts->balance($scenario->alice, $scenario->chip)->available->units);
        self::assertSame(4200, $scenario->accounts->balance($scenario->bob, $scenario->chip)->available->units);
        (new LedgerAudit($scenario->store))->verify();
    }
}
