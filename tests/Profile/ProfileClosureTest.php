<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Profile;

use DomainException;
use P5ych0\GamePlayer\Funds\AssetDefinition;
use P5ych0\GamePlayer\Funds\Assets;
use P5ych0\GamePlayer\Funds\EngineReference;
use P5ych0\GamePlayer\Funds\ReservationState;
use P5ych0\GamePlayer\History\GameFinish;
use P5ych0\GamePlayer\History\GameHistory;
use P5ych0\GamePlayer\History\GameStart;
use P5ych0\GamePlayer\Identity\ParticipationId;
use P5ych0\GamePlayer\Profile\ProfileRepository;
use P5ych0\GamePlayer\Profile\ProfileStatus;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\TestCase;

final class ProfileClosureTest extends TestCase
{
    public function testStandaloneActivatedReservePreventsClosureEvenWithoutHistory(): void
    {
        $s = new PlayerScenario();
        $s->credit($s->alice);
        $request = $s->request($s->alice, 'seat');
        $s->reserves->reserve($request);
        $s->reserves->activate($request, 'game');
        $s->profiles->changeStatus($s->bob, ProfileStatus::Closed);
        $this->expectException(DomainException::class);
        $s->profiles->changeStatus($s->alice, ProfileStatus::Closed);
    }

    public function testWaitingHoldCanStillBeReleasedOnceAfterClosure(): void
    {
        $s = new PlayerScenario();
        $s->credit($s->alice);
        $request = $s->request($s->alice, 'seat');
        $s->reserves->reserve($request);
        $s->profiles->changeStatus($s->alice, ProfileStatus::Blocked);
        // Even explicitly archivable points cannot be closed while held.
        $profiles = new ProfileRepository($s->store, new Assets([new AssetDefinition($s->chip, 2, false)]));
        try {
            $profiles->changeStatus($s->alice, ProfileStatus::Closed);
            self::fail('Closed with an unresolved hold.');
        } catch (DomainException) {
            self::assertSame(ProfileStatus::Blocked, $profiles->get($s->alice)->status);
        }
        self::assertSame(ReservationState::Released, $s->reserves->release($request->id)->state);
        $profiles->changeStatus($s->alice, ProfileStatus::Closed);
        try {
            $s->reserves->activate($request, 'match');
            self::fail('A closed profile activated a waiting hold.');
        } catch (DomainException) {
            self::assertSame(ProfileStatus::Closed, $s->profiles->get($s->alice)->status);
        }
        foreach ([1, 2] as $attempt) {
            self::assertSame(ReservationState::Released, $s->reserves->release($request->id)->state);
        }
        self::assertSame(3000, $s->accounts->balance($s->alice, $s->chip)->available->units);
    }

    public function testUnfundedGameMustFinishBeforeIrreversibleClosure(): void
    {
        $s = new PlayerScenario();
        $history = new GameHistory($s->store);
        $start = new GameStart(new EngineReference('example', 'instance'), 'game', 'free',
            $s->alice, new ParticipationId('seat'), $s->clock->now());
        $history->start($start);
        $s->profiles->changeStatus($s->alice, ProfileStatus::Blocked);
        try {
            $s->profiles->changeStatus($s->alice, ProfileStatus::Closed);
            self::fail('An unfinished participation became permanently inaccessible.');
        } catch (DomainException) {
            self::assertSame(ProfileStatus::Blocked, $s->profiles->get($s->alice)->status);
        }
        $history->finish($start, new GameFinish($s->clock->now(), 'complete'));
        $s->profiles->changeStatus($s->alice, ProfileStatus::Closed);
        $s->profiles->changeStatus($s->alice, ProfileStatus::Closed);
        self::assertSame(ProfileStatus::Closed, $s->profiles->get($s->alice)->status);
        $this->expectException(DomainException::class);
        $s->profiles->changeStatus($s->alice, ProfileStatus::Blocked);
    }
}
