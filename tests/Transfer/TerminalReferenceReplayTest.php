<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Transfer;

use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\TransferScenario;
use P5ych0\GamePlayer\Transfer\Direction;
use P5ych0\GamePlayer\Transfer\TransferRepository;
use P5ych0\GamePlayer\Transfer\TransferResult;
use P5ych0\GamePlayer\Transfer\TransferStatus;
use P5ych0\GamePlayer\Transfer\VerifiedProviderEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TerminalReferenceReplayTest extends TestCase
{
    public function testReplayingSuccessWithoutAReferencePreservesThePendingReference(): void
    {
        $s = new TransferScenario();
        $store = $s->players->store;
        $operations = new TransferRepository($store);
        $request = $s->request('top-up', 200);
        $s->funds->topUp($request, $s->provider);
        $pending = new TransferResult($request, Direction::TopUp, TransferStatus::Pending, 'R1');
        $s->finalizer->confirm($pending);
        self::assertSame('R1', $operations->get($request->id)->providerRef);

        // Exercise direct replies without event IDs so the event filter cannot mask false conflicts.
        $success = new TransferResult($request, Direction::TopUp, TransferStatus::Succeeded);
        $receipt = $s->finalizer->confirm($success);
        self::assertSame(TransferStatus::Succeeded, $receipt->status);
        self::assertSame('R1', $operations->get($request->id)->providerRef);
        self::assertSame([], $store->scan(RecordKind::Reconciliation));
        self::assertSame($receipt->toArray(), $s->finalizer->confirm($success)->toArray());
        self::assertSame('R1', $operations->get($request->id)->providerRef);
        self::assertSame([], $store->scan(RecordKind::Reconciliation));

        // A genuinely different terminal status still needs reconciliation.
        $failure = new TransferResult($request, Direction::TopUp, TransferStatus::Failed);
        self::assertSame($receipt->toArray(), $s->finalizer->confirm($failure)->toArray());
        self::assertCount(1, $store->scan(RecordKind::Reconciliation));
        self::assertCount(1, $store->scan(RecordKind::Journal));
        self::assertSame(200, $s->funds->balance($request->player, $request->amount->asset)->available->units);
        (new LedgerAudit($store))->verify();
    }

    public static function withdrawals(): array
    {
        return [[TransferStatus::Succeeded, 2800], [TransferStatus::Failed, 3000]];
    }

    #[DataProvider('withdrawals')]
    public function testWithdrawalPreservesTheReferenceButReportsAnExplicitReplacement(TransferStatus $status, int $remaining): void
    {
        $s = new TransferScenario();
        $s->players->credit($s->players->alice);
        $request = $s->request('withdrawal', 200);
        $s->funds->withdraw($request, $s->provider);
        $s->finalizer->confirm(new TransferResult($request, Direction::Withdrawal, TransferStatus::Pending, 'R1'));
        $final = new TransferResult($request, Direction::Withdrawal, $status);
        $receipt = $s->finalizer->confirm($final);
        $store = $s->players->store;
        $journal = $store->scan(RecordKind::Journal);
        foreach (['first', 'second'] as $id) {
            $event = VerifiedProviderEvent::authenticated($request->providerId, $id);
            self::assertSame($receipt->toArray(), $s->finalizer->confirm($final, $event)->toArray());
        }
        self::assertSame([], $store->scan(RecordKind::Reconciliation));
        $change = new TransferResult($request, Direction::Withdrawal, $status, 'R2');
        $event = VerifiedProviderEvent::authenticated($request->providerId, 'late');
        self::assertSame($receipt->toArray(), $s->finalizer->confirm($change, $event)->toArray());
        self::assertSame($receipt->toArray(), $s->finalizer->confirm($change, $event)->toArray());
        $conflicts = array_values($store->scan(RecordKind::Reconciliation));
        self::assertCount(1, $conflicts);
        self::assertSame('R2', $conflicts[0]['data']['provider_ref']);
        self::assertSame('R1', (new TransferRepository($store))->get($request->id)->providerRef);
        self::assertSame($journal, $store->scan(RecordKind::Journal));
        $balance = $s->funds->balance($request->player, $request->amount->asset);
        self::assertSame($remaining, $balance->available->units);
        self::assertSame(0, $balance->reservedForWithdrawal->units);
        (new LedgerAudit($store))->verify();
    }
}
