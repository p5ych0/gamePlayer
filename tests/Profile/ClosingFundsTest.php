<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Profile;

use Closure;
use DomainException;
use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Funds\AssetDefinition;
use P5ych0\GamePlayer\Funds\AssetId;
use P5ych0\GamePlayer\Funds\Assets;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Profile\ProfileRepository;
use P5ych0\GamePlayer\Profile\ProfileStatus;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\TransferScenario;
use P5ych0\GamePlayer\Transfer\PlayerFundsService;
use P5ych0\GamePlayer\Transfer\TransferRequest;
use P5ych0\GamePlayer\Transfer\TransferStatus;
use P5ych0\GamePlayer\Transfer\TransferWorker;
use PHPUnit\Framework\TestCase;

final class ClosingFundsTest extends TestCase
{
    private function reject(Closure $command): void
    {
        try {
            $command();
            self::fail('Accepted an invalid financial transition.');
        } catch (DomainException $error) {
            self::assertNotSame('', $error->getMessage());
        }
    }

    public function testPendingTopUpAndLateCreditBlockClosureUntilConfirmedWithdrawal(): void
    {
        $s = new TransferScenario();
        $p = $s->players;
        $request = $s->request();
        $s->provider->behavior = 'timeout-after';
        $s->funds->topUp($request, $s->provider);
        $close = fn (): mixed => $p->profiles->changeStatus($p->alice, ProfileStatus::Closed);
        $this->reject($close);
        self::assertSame(TransferStatus::Pending, $s->worker->dispatch($request->id)->status);
        $p->profiles->changeStatus($p->alice, ProfileStatus::Blocked);
        $this->reject($close);
        $p->clock->timestamp += 30;
        self::assertSame(TransferStatus::Succeeded, $s->worker->dispatch($request->id)->status);
        $this->reject($close);
        self::assertSame(ProfileStatus::Blocked, $p->profiles->get($p->alice)->status);
        $cashOut = $s->request('withdraw');
        $this->reject(fn (): mixed => $s->funds->withdraw($cashOut, $s->provider));
        $p->profiles->changeStatus($p->alice, ProfileStatus::Active);
        $s->funds->withdraw($cashOut, $s->provider);
        $this->reject($close);
        $s->provider->behavior = 'success';
        $receipt = $s->worker->dispatch($cashOut->id);
        self::assertSame(TransferStatus::Succeeded, $receipt->status);
        $close();
        $close();
        self::assertSame($receipt->toArray(), $s->funds->withdraw($cashOut, $s->provider)->toArray());
        self::assertSame(0, $p->accounts->balance($p->alice, $p->chip)->available->units);
        self::assertCount(3, $p->store->scan(RecordKind::Journal));
        (new LedgerAudit($p->store))->verify();
    }

    public function testWithdrawalRefusalDuringBlockKeepsRecoveredFundsAccessible(): void
    {
        $s = new TransferScenario();
        $p = $s->players;
        $p->credit($p->alice);
        $request = $s->request();
        $s->funds->withdraw($request, $s->provider);
        $s->provider->behavior = 'pending';
        self::assertSame(TransferStatus::Pending, $s->worker->dispatch($request->id)->status);
        $p->profiles->changeStatus($p->alice, ProfileStatus::Blocked);
        $close = fn (): mixed => $p->profiles->changeStatus($p->alice, ProfileStatus::Closed);
        $this->reject($close);
        $refusal = $s->provider->resolve($request->id, TransferStatus::Failed);
        $s->finalizer->confirm($refusal);
        $s->finalizer->confirm($refusal);
        $this->reject($close);
        $p->profiles->changeStatus($p->alice, ProfileStatus::Active);
        self::assertSame(3000, $p->accounts->balance($p->alice, $p->chip)->available->units);
        self::assertSame(0, $p->accounts->balance($p->alice, $p->chip)->reservedForWithdrawal->units);
        (new LedgerAudit($p->store))->verify();
    }

    public function testClosedProfileRejectsFreshCreditAndReversalButReplaysPreviousReceipt(): void
    {
        $p = (new TransferScenario())->players;
        $p->credit($p->alice);
        $original = new OperationId('fixture-' . $p->alice->value);
        $reversal = new OperationId('reverse');
        $receipt = $p->book->compensate($original, $reversal, $p->clock->now());
        $p->profiles->changeStatus($p->alice, ProfileStatus::Closed);
        self::assertEquals($receipt, $p->book->compensate($original, $reversal, $p->clock->now()));
        $this->reject(fn (): mixed => $p->book->compensate($reversal, new OperationId('new'), $p->clock->now()));
        self::assertCount(2, $p->store->scan(RecordKind::Journal));
        $p->profiles->changeStatus($p->bob, ProfileStatus::Closed);
        $this->reject(fn (): mixed => $p->credit($p->bob));
        (new LedgerAudit($p->store))->verify();
    }

    public function testHostMayArchiveOnlyExplicitlyNonWithdrawableAssets(): void
    {
        $s = new TransferScenario();
        $p = $s->players;
        $points = new AssetId('POINT');
        $assets = new Assets([new AssetDefinition($p->chip, 2), new AssetDefinition($points, 1, false)]);
        $profiles = new ProfileRepository($p->store, $assets);
        $funds = new PlayerFundsService($p->store, $s->registry, $p->clock, $assets);
        $worker = new TransferWorker($p->store, $s->registry, $p->clock, $assets);
        $bonus = new TransferRequest(new OperationId('bonus'), $p->alice, new Amount($points, 7), 'demo');
        $funds->topUp($bonus, $s->provider);
        self::assertSame(TransferStatus::Succeeded, $worker->dispatch($bonus->id)->status);
        $this->reject(fn (): mixed => $p->profiles->changeStatus($p->alice, ProfileStatus::Closed));
        $withdraw = new TransferRequest(new OperationId('invalid'), $p->alice, $bonus->amount, 'demo');
        $this->reject(fn (): mixed => $funds->withdraw($withdraw, $s->provider));
        self::assertCount(1, $p->store->scan(RecordKind::Outbox));
        $p->credit($p->alice);
        $close = fn (): mixed => $profiles->changeStatus($p->alice, ProfileStatus::Closed);
        $this->reject($close);
        $cashOut = $s->request();
        $funds->withdraw($cashOut, $s->provider);
        $worker->dispatch($cashOut->id);
        $journal = $p->store->scan(RecordKind::Journal);
        $close();
        self::assertSame(7, $funds->balance($p->alice, $points)->available->units);
        self::assertSame($journal, $p->store->scan(RecordKind::Journal));
        self::assertSame(ProfileStatus::Closed, $profiles->get($p->alice)->status);
        (new LedgerAudit($p->store))->verify();
    }
}
