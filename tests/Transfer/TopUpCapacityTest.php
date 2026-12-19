<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Transfer;

use OverflowException;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Funds\AssetId;
use P5ych0\GamePlayer\Funds\AssetDefinition;
use P5ych0\GamePlayer\Funds\Assets;
use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Transfer\PlayerFundsService;
use P5ych0\GamePlayer\Transfer\TransferRequest;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\TransferScenario;
use P5ych0\GamePlayer\Transfer\TransferStatus;
use P5ych0\GamePlayer\Transfer\TransferWorker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TopUpCapacityTest extends TestCase
{
    public function testOverflowIsRejectedBeforeIntentAndProvider(): void
    {
        $s = new TransferScenario();
        $s->players->credit($s->players->alice, 2);
        try {
            $s->funds->topUp($s->request(units: PHP_INT_MAX - 1), $s->provider);
            self::fail('Unrepresentable future credit was accepted.');
        } catch (OverflowException) {
            self::assertSame([], $s->players->store->scan(RecordKind::Transfer));
            self::assertSame([], $s->players->store->scan(RecordKind::Outbox));
            self::assertSame([], $s->provider->calls);
        }
    }

    public static function excessIssuance(): array
    {
        // MAX + 1 is a deliberate supply policy; MAX + 2 exceeds control-account capacity.
        return ['aggregate supply policy' => [1], 'control account overflow' => [2]];
    }

    #[DataProvider('excessIssuance')]
    public function testPendingCreditPreventsOtherIssuanceButExactBoundarySucceeds(int $extra): void
    {
        $s = new TransferScenario();
        $request = $s->request(units: PHP_INT_MAX - 1);
        $s->funds->topUp($request, $s->provider);
        $s->players->credit($s->players->bob, 1);
        try {
            $s->funds->topUp($s->request('extra', $extra), $s->provider);
            self::fail('Pending capacity was ignored.');
        } catch (OverflowException) {
            self::assertCount(1, $s->players->store->scan(RecordKind::Transfer));
        }
        self::assertSame(TransferStatus::Succeeded, $s->worker->dispatch($request->id)->status);
        self::assertSame(PHP_INT_MAX - 1, $s->funds->balance($request->player, $request->amount->asset)->total()->units);
        self::assertSame(TransferStatus::Succeeded, $s->funds->topUp($request, $s->provider)->status);
        (new LedgerAudit($s->players->store))->verify();
    }

    #[DataProvider('excessIssuance')]
    public function testDirectIssuanceCannotConsumePromisedCapacity(int $extra): void
    {
        $s = new TransferScenario();
        $s->funds->topUp($s->request(units: PHP_INT_MAX), $s->provider);
        $this->expectException(OverflowException::class);
        $s->players->credit($s->players->bob, $extra);
    }
    public function testUnknownOutcomePreservesCapacityThenLateSuccessReleasesItOnce(): void
    {
        $s = new TransferScenario();
        $request = $s->request(units: PHP_INT_MAX);
        $s->funds->topUp($request, $s->provider);
        $s->provider->behavior = 'timeout-after';
        self::assertSame(TransferStatus::Pending, $s->worker->dispatch($request->id)->status);
        self::assertSame(PHP_INT_MAX, $s->players->store->read(RecordKind::Capacity, 'CHIP')['pending']);
        self::assertSame(0, $s->funds->balance($request->player, $request->amount->asset)->total()->units);
        $s->players->clock->timestamp += 30;
        $worker = new TransferWorker($s->players->store, $s->registry, $s->players->clock);
        self::assertSame(TransferStatus::Succeeded, $worker->dispatch($request->id)->status);
        self::assertSame(TransferStatus::Succeeded, $worker->dispatch($request->id)->status);
        self::assertSame(0, $s->players->store->read(RecordKind::Capacity, 'CHIP')['pending']);
        self::assertSame(1, $s->provider->effects);
        $reserve = $s->players->request($s->players->alice, 'maximum', PHP_INT_MAX);
        $s->players->reserves->reserve($reserve);
        $s->players->reserves->release($reserve->id);
        self::assertSame(PHP_INT_MAX, $s->funds->balance($request->player, $request->amount->asset)->total()->units);
        (new LedgerAudit($s->players->store))->verify();
    }

    public function testFailureReleasesCapacityForAnotherIntentAndReplayDoesNotReleaseTwice(): void
    {
        $s = new TransferScenario();
        $request = $s->request(units: PHP_INT_MAX);
        $s->funds->topUp($request, $s->provider);
        $s->provider->behavior = 'failure';
        self::assertSame(TransferStatus::Failed, $s->worker->dispatch($request->id)->status);
        self::assertSame(TransferStatus::Failed, $s->worker->dispatch($request->id)->status);
        self::assertSame(0, $s->players->store->read(RecordKind::Capacity, 'CHIP')['pending']);
        self::assertSame(TransferStatus::Pending, $s->funds->topUp($s->request('next', PHP_INT_MAX), $s->provider)->status);
        self::assertSame([], $s->players->store->scan(RecordKind::Journal));
    }
    public function testEachAssetHasIndependentCapacity(): void
    {
        $s = new TransferScenario();
        $other = new AssetId('POINT');
        $assets = new Assets([new AssetDefinition($s->players->chip, 2), new AssetDefinition($other, 1)]);
        $funds = new PlayerFundsService($s->players->store, $s->registry, $s->players->clock, $assets);
        $worker = new TransferWorker($s->players->store, $s->registry, $s->players->clock, $assets);
        foreach ([$s->players->chip, $other] as $asset) {
            $request = new TransferRequest(new OperationId('max-' . $asset->value), $s->players->alice,
                new Amount($asset, PHP_INT_MAX), $s->provider->id());
            $funds->topUp($request, $s->provider);
            self::assertSame(TransferStatus::Succeeded, $worker->dispatch($request->id)->status);
            self::assertSame(PHP_INT_MAX, $funds->balance($s->players->alice, $asset)->total()->units);
        }
        (new LedgerAudit($s->players->store))->verify();
    }
}
