<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests;

use DomainException;
use P5ych0\GamePlayer\Funds\JournalEntry;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use P5ych0\GamePlayer\Tests\Support\TransferScenario;
use P5ych0\GamePlayer\Transfer\Direction;
use P5ych0\GamePlayer\Transfer\TransferResult;
use P5ych0\GamePlayer\Transfer\TransferStatus;
use P5ych0\GamePlayer\Transfer\VerifiedProviderEvent;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PostingIntegrityTest extends TestCase
{
    public function testAnOriginalPostingCanBeReversedOnlyOnceAcrossCorrectionIds(): void
    {
        $scenario = new TransferScenario();
        $players = $scenario->players;
        $entries = [];
        // Two deposits ensure a second reversal would have enough available funds.
        foreach (['deposit-1', 'deposit-2'] as $id) {
            $request = $scenario->request($id, 200);
            $scenario->funds->topUp($request, $scenario->provider);
            $receipt = $scenario->worker->dispatch($request->id);
            self::assertSame(TransferStatus::Succeeded, $receipt->status);
            $entries[] = $receipt->ledgerEntries[0];
        }
        self::assertNotSame($entries[0], $entries[1]);
        self::assertSame(400, $players->accounts->balance($players->alice, $players->chip)->available->units);
        $original = new OperationId($entries[0]);
        $id = new OperationId('correction-1');
        $now = $players->clock->now();
        $first = $players->book->compensate($original, $id, $now);
        self::assertSame($first->toArray(), $players->book->compensate($original, $id, $now)->toArray());
        $journal = $players->store->scan(RecordKind::Journal);
        self::assertCount(3, $journal);
        self::assertSame(200, $players->accounts->balance($players->alice, $players->chip)->available->units);

        try {
            $players->book->compensate($original, new OperationId('correction-2'), $now + 1);
        } catch (DomainException) {
            // Either rejecting the duplicate or returning the first receipt is acceptable.
        }

        self::assertSame(200, $players->accounts->balance($players->alice, $players->chip)->available->units);
        self::assertSame($journal, $players->store->scan(RecordKind::Journal));
        (new LedgerAudit($players->store))->verify();
    }

    public function testOuterRollbackRestoresTheReversalClaimAndBlocksDirectPostingBypass(): void
    {
        $players = new PlayerScenario();
        $players->credit($players->alice);
        $original = new OperationId('fixture-'.$players->alice->value);
        $now = $players->clock->now();
        try {
            $players->store->run(function () use ($players, $original, $now): void {
                $players->book->compensate($original, new OperationId('rolled-back'), $now);
                self::assertCount(1, $players->store->scan(RecordKind::Unique));
                throw new RuntimeException('outer rollback');
            });
            self::fail('An outer failure must roll back the correction.');
        } catch (RuntimeException $error) {
            self::assertSame('outer rollback', $error->getMessage());
        }
        self::assertSame([], $players->store->scan(RecordKind::Unique));
        self::assertCount(1, $players->store->scan(RecordKind::Journal));
        self::assertSame(3000, $players->accounts->balance($players->alice, $players->chip)->available->units);
        $id = new OperationId('committed');
        $receipt = $players->book->compensate($original, $id, $now);
        self::assertSame($receipt->toArray(), $players->book->compensate($original, $id, $now + 60)->toArray());
        $entry = $players->store->read(RecordKind::Journal, $id->value)['entry'];
        $entry['id'] = 'bypass';
        $players->credit($players->bob);
        foreach (['correction', 'other'] as $type) {
            $entry['type'] = $type;
            $entry['lines'][1]['player_id'] = $players->bob->value;
            try {
                $players->book->post(JournalEntry::fromArray($entry));
                self::fail('Direct corrections bypassed the original posting claim.');
            } catch (DomainException) {
                self::assertSame(3000, $players->accounts->balance($players->bob, $players->chip)->available->units);
            }
        }
        (new LedgerAudit($players->store))->verify();
    }

    public function testContradictoryLateEventCannotClaimAnotherTransfersProviderReference(): void
    {
        $scenario = new TransferScenario();
        $players = $scenario->players;
        $first = $scenario->request('deposit-1', 200);
        $second = $scenario->request('deposit-2', 400);
        $scenario->funds->topUp($first, $scenario->provider);
        $scenario->funds->topUp($second, $scenario->provider);
        $initial = new TransferResult($first, Direction::TopUp, TransferStatus::Succeeded, 'ref-1');
        $original = $scenario->finalizer->confirm($initial);
        self::assertSame(TransferStatus::Succeeded, $original->status);
        $late = new TransferResult($first, Direction::TopUp, TransferStatus::Failed, 'ref-2');
        $event = VerifiedProviderEvent::authenticated($first->providerId, 'late-event');
        self::assertSame($original->toArray(), $scenario->finalizer->confirm($late, $event)->toArray());
        self::assertSame($original->toArray(), $scenario->finalizer->confirm($late, $event)->toArray());
        self::assertCount(1, $players->store->scan(RecordKind::Reconciliation));
        self::assertCount(1, $players->store->scan(RecordKind::Journal));
        self::assertSame(200, $players->accounts->balance($players->alice, $players->chip)->available->units);

        $legitimate = new TransferResult($second, Direction::TopUp, TransferStatus::Succeeded, 'ref-2');
        $validEvent = VerifiedProviderEvent::authenticated($second->providerId, 'valid-event');
        try {
            $receipt = $scenario->finalizer->confirm($legitimate, $validEvent);
        } catch (DomainException $error) {
            self::fail('The late event blocked a valid confirmation. ' . $error->getMessage());
        }
        self::assertSame(TransferStatus::Succeeded, $receipt->status);
        self::assertSame($receipt->toArray(), $scenario->finalizer->confirm($legitimate, $validEvent)->toArray());
        self::assertSame(600, $players->accounts->balance($players->alice, $players->chip)->available->units);
        self::assertCount(2, $players->store->scan(RecordKind::Journal));
        self::assertCount(1, $players->store->scan(RecordKind::Reconciliation));
        (new LedgerAudit($players->store))->verify();
    }

    public function testAlreadyOwnedProviderReferenceCannotBlockReconciliation(): void
    {
        $scenario = new TransferScenario();
        $players = $scenario->players;
        $first = $scenario->request('deposit-1', 200);
        $second = $scenario->request('deposit-2', 400);
        $scenario->funds->topUp($first, $scenario->provider);
        $scenario->funds->topUp($second, $scenario->provider);
        $original = $scenario->finalizer->confirm(new TransferResult($first, Direction::TopUp, TransferStatus::Succeeded, 'ref-1'));
        $other = $scenario->finalizer->confirm(new TransferResult($second, Direction::TopUp, TransferStatus::Succeeded, 'ref-2'));
        $late = new TransferResult($first, Direction::TopUp, TransferStatus::Failed, 'ref-2');
        $event = VerifiedProviderEvent::authenticated($first->providerId, 'late-event');
        foreach ([1, 2] as $delivery) {
            self::assertSame($original->toArray(), $scenario->finalizer->confirm($late, $event)->toArray());
            self::assertSame($other->toArray(), $scenario->funds->topUp($second, $scenario->provider)->toArray());
            $log = array_values($players->store->scan(RecordKind::Reconciliation));
            self::assertCount(1, $log);
            self::assertSame('deposit-1', $log[0]['operation_id']);
            self::assertSame('ref-2', $log[0]['data']['provider_ref']);
            self::assertCount(2, $players->store->scan(RecordKind::Journal));
            self::assertSame(600, $players->accounts->balance($players->alice, $players->chip)->available->units);
        }
        (new LedgerAudit($players->store))->verify();
    }
}
