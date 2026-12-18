<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Transfer;

use DomainException;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\TransferScenario;
use P5ych0\GamePlayer\Transfer\TransferStatus;
use PHPUnit\Framework\TestCase;

final class TransferLifecycleTest extends TestCase
{
    public function testTopUpIntentCommitsBeforeTheProviderAndCreditsExactlyOnce(): void
    {
        $scenario = new TransferScenario();
        $request = $scenario->request();
        $receipt = $scenario->funds->topUp($request, $scenario->provider);
        self::assertSame(TransferStatus::Pending, $receipt->status);
        self::assertSame([], $scenario->provider->calls);
        self::assertSame(0, $scenario->funds->balance($request->player, $request->amount->asset)->available->units);
        self::assertSame(TransferStatus::Succeeded, $scenario->worker->dispatch($request->id)->status);
        $repeat = $scenario->funds->topUp($request, $scenario->provider);
        self::assertSame(TransferStatus::Succeeded, $repeat->status);
        $scenario->worker->dispatch($request->id);
        self::assertSame(1, $scenario->provider->effects);
        self::assertCount(1, $scenario->players->store->scan(RecordKind::Journal));
        self::assertCount(1, $scenario->players->store->scan(RecordKind::Outbox));
        self::assertSame(3000, $scenario->funds->balance($request->player, $request->amount->asset)->available->units);
        (new LedgerAudit($scenario->players->store))->verify();
    }

    public function testWithdrawalHoldsFirstAndSuccessDoesNotDebitAvailableAgain(): void
    {
        $scenario = new TransferScenario();
        $scenario->players->credit($scenario->players->alice);
        $request = $scenario->request(units: 200);
        $scenario->funds->withdraw($request, $scenario->provider);
        $balance = $scenario->funds->balance($request->player, $request->amount->asset);
        self::assertSame(2800, $balance->available->units);
        self::assertSame(200, $balance->reservedForWithdrawal->units);
        self::assertSame([], $scenario->provider->calls);
        $scenario->worker->dispatch($request->id);
        $balance = $scenario->funds->balance($request->player, $request->amount->asset);
        self::assertSame(2800, $balance->available->units);
        self::assertSame(0, $balance->reservedForWithdrawal->units);
        (new LedgerAudit($scenario->players->store))->verify();
    }

    public function testFailureReleasesAWithdrawalAndDoesNotCreditATopUp(): void
    {
        $scenario = new TransferScenario();
        $scenario->players->credit($scenario->players->alice);
        $scenario->provider->behavior = 'failure';
        $withdrawal = $scenario->request(units: 200);
        $scenario->funds->withdraw($withdrawal, $scenario->provider);
        self::assertSame(TransferStatus::Failed, $scenario->worker->dispatch($withdrawal->id)->status);
        self::assertSame(3000, $scenario->funds->balance($withdrawal->player, $withdrawal->amount->asset)->available->units);
        $before = count($scenario->players->store->scan(RecordKind::Journal));
        $topUp = $scenario->request('failed-top-up');
        $scenario->funds->topUp($topUp, $scenario->provider);
        self::assertSame(TransferStatus::Failed, $scenario->worker->dispatch($topUp->id)->status);
        self::assertCount($before, $scenario->players->store->scan(RecordKind::Journal));
        self::assertSame(0, $scenario->provider->effects);
    }

    public function testInsufficientFundsCreateNeitherIntentNorProviderWork(): void
    {
        $scenario = new TransferScenario();
        try {
            $scenario->funds->withdraw($scenario->request(), $scenario->provider);
            self::fail('Unfunded withdrawal was queued.');
        } catch (DomainException) {
            self::assertSame([], $scenario->players->store->scan(RecordKind::Transfer));
            self::assertSame([], $scenario->players->store->scan(RecordKind::Outbox));
            self::assertSame([], $scenario->provider->calls);
        }
    }

    public function testNestedCallerRollbackErasesTheIntentAndProviderDispatchIsForbidden(): void
    {
        $scenario = new TransferScenario();
        try {
            $scenario->players->store->run(function () use ($scenario): void {
                $request = $scenario->request();
                $scenario->funds->topUp($request, $scenario->provider);
                $scenario->worker->dispatch($request->id);
            });
            self::fail('Provider I/O was allowed before outer commit.');
        } catch (DomainException) {
            self::assertSame([], $scenario->players->store->scan(RecordKind::Transfer));
            self::assertSame([], $scenario->players->store->scan(RecordKind::Outbox));
            self::assertSame([], $scenario->provider->calls);
        }
    }
}
