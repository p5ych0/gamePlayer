<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Transfer;

use DomainException;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\TransferScenario;
use P5ych0\GamePlayer\Transfer\Direction;
use P5ych0\GamePlayer\Transfer\TransferResult;
use P5ych0\GamePlayer\Transfer\TransferStatus;
use P5ych0\GamePlayer\Transfer\VerifiedProviderEvent;
use PHPUnit\Framework\TestCase;

final class ProviderRecoveryTest extends TestCase
{
    public function testDeliveryErrorsAreDistinguishableAndNeverRefundAnUnknownWithdrawal(): void
    {
        $events = ['unavailable' => 'provider-unavailable', 'timeout-after' => 'provider-outcome-unknown',
            'malformed-after' => 'provider-response-rejected'];
        foreach ($events as $mode => $event) {
            $s = new TransferScenario();
            $p = $s->players;
            $p->credit($p->alice);
            $request = $s->request();
            $s->provider->behavior = $mode;
            $s->funds->withdraw($request, $s->provider);
            self::assertSame(TransferStatus::Pending, $s->worker->dispatch($request->id)->status);
            self::assertSame([$event], array_column($p->store->scan(RecordKind::Reconciliation), 'event'));
            self::assertSame(3000, $p->accounts->balance($p->alice, $p->chip)->reservedForWithdrawal->units);
            $p->clock->timestamp += 30;
            $s->provider->behavior = 'success';
            self::assertSame(TransferStatus::Succeeded, $s->worker->dispatch($request->id)->status);
            self::assertSame(1, $s->provider->effects);
            self::assertSame(0, $p->accounts->balance($p->alice, $p->chip)->reservedForWithdrawal->units);
            self::assertSame(0, $p->accounts->balance($p->alice, $p->chip)->available->units);
        }
    }

    public function testTimeoutAfterExecutionRemainsPendingThenReconcilesWithoutASecondTransfer(): void
    {
        $scenario = new TransferScenario(false);
        $request = $scenario->request();
        $scenario->provider->behavior = 'timeout-after';
        $scenario->funds->topUp($request, $scenario->provider);
        self::assertSame(TransferStatus::Pending, $scenario->worker->dispatch($request->id)->status);
        self::assertSame(1, $scenario->provider->effects);
        self::assertSame(0, $scenario->funds->balance($request->player, $request->amount->asset)->available->units);
        $scenario->players->clock->timestamp += 30;
        self::assertSame(TransferStatus::Succeeded, $scenario->worker->dispatch($request->id)->status);
        self::assertSame(['top-up', 'status'], $scenario->provider->calls);
        self::assertSame(1, $scenario->provider->effects);
        self::assertSame(3000, $scenario->funds->balance($request->player, $request->amount->asset)->available->units);
    }

    public function testAnUnknownNonIdempotentTransferIsNeverBlindlyResent(): void
    {
        $scenario = new TransferScenario(false);
        $scenario->provider->behavior = 'timeout-before';
        $request = $scenario->request();
        $scenario->funds->topUp($request, $scenario->provider);
        $scenario->worker->dispatch($request->id);
        $scenario->provider->behavior = 'success';
        foreach ([1, 2] as $attempt) {
            $scenario->players->clock->timestamp += 30;
            self::assertSame(TransferStatus::Pending, $scenario->worker->dispatch($request->id)->status);
        }
        self::assertSame(['top-up', 'status', 'status'], $scenario->provider->calls);
        self::assertSame(0, $scenario->provider->effects);
        self::assertSame([], $scenario->players->store->scan(RecordKind::Journal));
    }

    public function testAnIdempotentProviderCanRetryAfterExplicitlyUnknownDelivery(): void
    {
        $scenario = new TransferScenario();
        $scenario->provider->behavior = 'timeout-before';
        $request = $scenario->request();
        $scenario->funds->topUp($request, $scenario->provider);
        $scenario->worker->dispatch($request->id);
        $scenario->provider->behavior = 'success';
        $scenario->players->clock->timestamp += 30;
        self::assertSame(TransferStatus::Succeeded, $scenario->worker->dispatch($request->id)->status);
        self::assertSame(['top-up', 'status', 'top-up'], $scenario->provider->calls);
        self::assertSame(1, $scenario->provider->effects);
    }

    public function testRepeatedEventsDoNotPostTwiceAndContradictoryLateEventsOnlyReconcile(): void
    {
        $scenario = new TransferScenario();
        $scenario->provider->behavior = 'pending';
        $request = $scenario->request();
        $scenario->funds->topUp($request, $scenario->provider);
        $scenario->worker->dispatch($request->id);
        $result = $scenario->provider->resolve($request->id, TransferStatus::Succeeded);
        $event = VerifiedProviderEvent::authenticated('demo', 'event-1');
        $scenario->finalizer->confirm($result, $event);
        $scenario->finalizer->confirm($result, $event);
        $scenario->finalizer->confirm(new TransferResult($request, Direction::TopUp, TransferStatus::Failed, $result->providerRef),
            VerifiedProviderEvent::authenticated('demo', 'late-event'));
        self::assertCount(1, $scenario->players->store->scan(RecordKind::Journal));
        self::assertCount(1, $scenario->players->store->scan(RecordKind::Reconciliation));
        self::assertSame(3000, $scenario->funds->balance($request->player, $request->amount->asset)->available->units);
        $this->expectException(DomainException::class);
        $scenario->finalizer->confirm(new TransferResult($request, Direction::TopUp, TransferStatus::Failed, $result->providerRef), $event);
    }
}
