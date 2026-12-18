<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Storage;

use DomainException;
use Fiber;
use P5ych0\GamePlayer\Profile\ProfileStatus;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\TestCase;

final class MemoryStoreTest extends TestCase
{
    public function testNestedServicesDoNotCommitTheirCallersTransaction(): void
    {
        $scenario = new PlayerScenario();
        $before = $scenario->profiles->get($scenario->alice)->toArray();
        try {
            $scenario->store->run(function () use ($scenario): void {
                $scenario->profiles->changeStatus($scenario->alice, ProfileStatus::Blocked);
                $scenario->credit($scenario->alice);
                throw new DomainException('Abort caller transaction.');
            });
            self::fail('Outer rollback was ignored.');
        } catch (DomainException) {
            self::assertSame($before, $scenario->profiles->get($scenario->alice)->toArray());
            self::assertSame([], $scenario->store->scan(RecordKind::Journal));
            self::assertSame([], $scenario->store->scan(RecordKind::Account));
        }
    }

    public function testAnotherFiberCannotReadUncommittedProfilesAndSeparateStoresStayIndependent(): void
    {
        $scenario = new PlayerScenario();
        $other = new PlayerScenario();
        $fiber = new Fiber(function () use ($scenario): void {
            $scenario->store->run(function () use ($scenario): void {
                $scenario->profiles->changeStatus($scenario->alice, ProfileStatus::Blocked);
                Fiber::suspend();
            });
        });
        $fiber->start();
        self::assertSame(ProfileStatus::Active, $other->profiles->get($other->alice)->status);
        try {
            $scenario->profiles->get($scenario->alice);
            self::fail('Uncommitted profile state crossed coroutine boundaries.');
        } catch (DomainException) {
            self::assertTrue($fiber->isSuspended());
        }
        $fiber->resume();
        self::assertSame(ProfileStatus::Blocked, $scenario->profiles->get($scenario->alice)->status);
    }

    public function testPersistenceRejectsWritesOutsideTransactionsAndDetachesReturnedArrays(): void
    {
        $scenario = new PlayerScenario();
        $record = $scenario->store->read(RecordKind::Profile, $scenario->alice->value);
        $record['status'] = 'blocked';
        self::assertSame(ProfileStatus::Active, $scenario->profiles->get($scenario->alice)->status);
        $this->expectException(DomainException::class);
        $scenario->store->replace(RecordKind::Profile, $scenario->alice->value, $record);
    }
}
