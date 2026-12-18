<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Funds;

use DomainException;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Funds\ReservationState;
use P5ych0\GamePlayer\Profile\ProfileStatus;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\TestCase;

final class ReservationTest extends TestCase
{
    public function testHoldMovesAvailableFundsAndExpiryReturnsThemExactlyOnce(): void
    {
        $scenario = new PlayerScenario();
        $scenario->credit($scenario->alice);
        $request = $scenario->request($scenario->alice, 'seat-2');
        $reserve = $scenario->reserves->reserve($request);
        self::assertSame($reserve->toArray(), $scenario->reserves->reserve($request)->toArray());
        $balance = $scenario->accounts->balance($scenario->alice, $scenario->chip);
        self::assertSame(1800, $balance->available->units);
        self::assertSame(1200, $balance->reservedForPlay->units);
        self::assertSame(3000, $balance->total()->units);
        $scenario->clock->timestamp += 600;
        $released = $scenario->reserves->release($request->id, true);
        self::assertSame(ReservationState::Expired, $released->state);
        self::assertSame($released->toArray(), $scenario->reserves->release($request->id, true)->toArray());
        self::assertSame(3000, $scenario->accounts->balance($scenario->alice, $scenario->chip)->available->units);
        self::assertCount(3, $scenario->store->scan(RecordKind::Journal));
        (new LedgerAudit($scenario->store))->verify();
    }

    public function testActiveReservationNeverExpiresAndDoesNotChargeAgain(): void
    {
        $scenario = new PlayerScenario();
        $scenario->credit($scenario->alice);
        $request = $scenario->request($scenario->alice, 'seat-2');
        $scenario->reserves->reserve($request);
        $active = $scenario->reserves->activate($request, 'match-1');
        self::assertSame(ReservationState::Active, $active->state);
        self::assertSame($active->toArray(), $scenario->reserves->activate($request, 'match-1')->toArray());
        self::assertCount(2, $scenario->store->scan(RecordKind::Journal));
        $scenario->clock->timestamp += 1000;
        $this->expectException(DomainException::class);
        $scenario->reserves->release($request->id, true);
    }

    public function testTwoBuyInsCannotSpendTheSameAvailableBalance(): void
    {
        $scenario = new PlayerScenario();
        $scenario->credit($scenario->alice, 1800);
        $scenario->reserves->reserve($scenario->request($scenario->alice, 'first'));
        try {
            $scenario->reserves->reserve($scenario->request($scenario->alice, 'second', instance: 'table-2'));
            self::fail('Two contributions spent the same balance.');
        } catch (DomainException) {
            self::assertSame(600, $scenario->accounts->balance($scenario->alice, $scenario->chip)->available->units);
            self::assertCount(1, $scenario->store->scan(RecordKind::Reserve));
        }
    }

    public function testBlockingPreventsNewPlayButDoesNotEraseExistingFunds(): void
    {
        $scenario = new PlayerScenario();
        $scenario->credit($scenario->alice);
        $scenario->profiles->changeStatus($scenario->alice, ProfileStatus::Blocked);
        try {
            $scenario->reserves->reserve($scenario->request($scenario->alice, 'first'));
            self::fail('A blocked profile began a game.');
        } catch (DomainException) {
            self::assertSame(3000, $scenario->accounts->balance($scenario->alice, $scenario->chip)->available->units);
            self::assertSame([], $scenario->store->scan(RecordKind::Reserve));
        }
    }
}
