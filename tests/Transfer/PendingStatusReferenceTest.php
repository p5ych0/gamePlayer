<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Transfer;

use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use P5ych0\GamePlayer\Transfer\Direction;
use P5ych0\GamePlayer\Transfer\PlayerFundsService;
use P5ych0\GamePlayer\Transfer\ProviderRegistry;
use P5ych0\GamePlayer\Transfer\TransferRepository;
use P5ych0\GamePlayer\Transfer\TransferRequest;
use P5ych0\GamePlayer\Transfer\TransferResult;
use P5ych0\GamePlayer\Transfer\TransferStatus;
use P5ych0\GamePlayer\Transfer\TransferWorker;
use P5ych0\GamePlayer\Transfer\WithdrawalProvider;
use P5ych0\GamePlayer\Transfer\TopUpProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PendingStatusReferenceTest extends TestCase
{
    public static function directions(): array
    {
        return [[Direction::TopUp], [Direction::Withdrawal]];
    }

    #[DataProvider('directions')]
    public function testPendingPollSuppliesTheOnlyReferenceAfterALostResponse(Direction $direction): void
    {
        [$p, $id, $worker] = $this->startWithdrawal(null, 'R1', $direction);
        $operations = new TransferRepository($p->store);
        self::assertNull($operations->get($id)->providerRef);
        self::assertSame(['provider-outcome-unknown'], array_column($p->store->scan(RecordKind::Reconciliation), 'event'));

        // Success can arrive on an idempotent retry or the next status poll.
        $p->clock->timestamp += 30;
        $worker->dispatch($id);
        $p->clock->timestamp += 30;
        self::assertSame(TransferStatus::Succeeded, $worker->dispatch($id)->status);
        self::assertSame('R1', $operations->get($id)->providerRef);
        self::assertCount($direction === Direction::Withdrawal ? 3 : 2, $p->store->scan(RecordKind::Journal));
        $balance = $p->accounts->balance($p->alice, $p->chip);
        self::assertSame($direction === Direction::Withdrawal ? 2800 : 3200, $balance->available->units);
        self::assertSame(0, $balance->reservedForWithdrawal->units);
        (new LedgerAudit($p->store))->verify();
    }

    #[DataProvider('directions')]
    public function testChangedReferenceOnPendingPollCannotBeMaskedByARetry(Direction $direction): void
    {
        [$p, $id, $worker] = $this->startWithdrawal('R1', 'R2', $direction);
        $operations = new TransferRepository($p->store);
        self::assertSame('R1', $operations->get($id)->providerRef);
        $before = $p->store->scan(RecordKind::Journal);
        $p->clock->timestamp += 30;
        self::assertSame(TransferStatus::Pending, $worker->dispatch($id)->status);
        self::assertSame('R1', $operations->get($id)->providerRef);
        self::assertSame(['provider-response-rejected'], array_column($p->store->scan(RecordKind::Reconciliation), 'event'));
        self::assertSame($before, $p->store->scan(RecordKind::Journal));
        self::assertSame($direction === Direction::Withdrawal ? 200 : 0, $p->accounts->balance($p->alice, $p->chip)->reservedForWithdrawal->units);
        (new LedgerAudit($p->store))->verify();
    }

    private function startWithdrawal(?string $initialReference, string $pollReference, Direction $direction): array
    {
        $p = new PlayerScenario();
        $p->credit($p->alice);
        $id = new OperationId('withdrawal');
        $request = new TransferRequest($id, $p->alice, new Amount($p->chip, 200), 'demo');
        $success = new TransferResult($request, $direction, TransferStatus::Succeeded);
        $provider = $this->createMock($direction === Direction::Withdrawal ? WithdrawalProvider::class : TopUpProvider::class);
        $provider->method('id')->willReturn('demo');
        $provider->method('idempotent')->willReturn(true);
        $provider->method('status')->willReturn(
            new TransferResult($request, $direction, TransferStatus::Pending, $pollReference),
            $success
        );
        $attempt = 0;
        $provider->expects(self::once())->method($direction === Direction::Withdrawal ? 'withdraw' : 'topUp')->willReturnCallback(
            static function (TransferRequest $request) use (&$attempt, $initialReference, $success, $direction): TransferResult {
                if (++$attempt > 1) {
                    return $success;
                }
                if ($initialReference === null) {
                    throw new RuntimeException('Response lost after submission.');
                }

                return new TransferResult($request, $direction, TransferStatus::Pending, $initialReference);
            }
        );
        $registry = new ProviderRegistry($provider);
        $funds = new PlayerFundsService($p->store, $registry, $p->clock);
        $direction === Direction::Withdrawal ? $funds->withdraw($request, $provider) : $funds->topUp($request, $provider);
        $worker = new TransferWorker($p->store, $registry, $p->clock);
        self::assertSame(TransferStatus::Pending, $worker->dispatch($id)->status);

        return [$p, $id, $worker];
    }
}
