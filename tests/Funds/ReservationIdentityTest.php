<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Funds;

use DomainException;
use P5ych0\GamePlayer\Funds\PlayRequest;
use P5ych0\GamePlayer\Identity\ReservationId;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\TestCase;

final class ReservationIdentityTest extends TestCase
{
    public function testSecondHoldCannotClaimAnOccupiedSeatButReconfirmationAfterReleaseWorks(): void
    {
        $scenario = new PlayerScenario();
        $scenario->credit($scenario->alice);
        $scenario->credit($scenario->bob);
        $original = $scenario->request($scenario->alice, 'seat-2');
        $scenario->reserves->reserve($original);
        $bob = $scenario->request($scenario->bob, 'second');
        $sameSeat = new PlayRequest($bob->id, $bob->player, $bob->engine, $bob->participation, $original->seatId, $bob->amount, $bob->expiresAt);
        try {
            $scenario->reserves->reserve($sameSeat);
            self::fail('Two live holds claimed the same seat.');
        } catch (DomainException) {
            self::assertCount(1, $scenario->store->scan(RecordKind::Reserve));
            self::assertSame(3000, $scenario->accounts->balance($scenario->bob, $scenario->chip)->available->units);
        }
        $scenario->reserves->release($original->id);
        $renewed = new PlayRequest(new ReservationId('renewed'), $original->player, $original->engine, $original->participation,
            $original->seatId, $original->amount, $original->expiresAt);
        $scenario->reserves->reserve($renewed);
        self::assertSame(1800, $scenario->accounts->balance($scenario->alice, $scenario->chip)->available->units);
    }

    public function testExpiredHoldCannotActivateAndAnIdCannotChangeItsParticipation(): void
    {
        $scenario = new PlayerScenario();
        $scenario->credit($scenario->alice);
        $request = $scenario->request($scenario->alice, 'seat');
        $scenario->reserves->reserve($request);
        try {
            $scenario->reserves->reserve(new PlayRequest($request->id, $request->player, $request->engine,
                $request->participation, 'another-seat', $request->amount, $request->expiresAt));
            self::fail('A reserve ID changed terms.');
        } catch (DomainException) {
            self::assertCount(1, $scenario->store->scan(RecordKind::Reserve));
        }
        $scenario->clock->timestamp += 600;
        $this->expectException(DomainException::class);
        $scenario->reserves->activate($request, 'match');
    }
}
