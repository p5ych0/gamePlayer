<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Funds;

use DomainException;
use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Funds\AssetDefinition;
use P5ych0\GamePlayer\Funds\AssetId;
use P5ych0\GamePlayer\Funds\Assets;
use P5ych0\GamePlayer\Funds\Bucket;
use P5ych0\GamePlayer\Funds\JournalEntry;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Funds\LedgerLine;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\TransferScenario;
use P5ych0\GamePlayer\Transfer\Direction;
use P5ych0\GamePlayer\Transfer\PlayerFundsService;
use P5ych0\GamePlayer\Transfer\TransferOperation;
use P5ych0\GamePlayer\Transfer\TransferRequest;
use P5ych0\GamePlayer\Transfer\TransferStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PromisedCreditReconciliationTest extends TestCase
{
    public static function inconsistentAmounts(): array
    {
        return [
            'too low' => [199],
            'too high' => [201],
            'negative' => [-1],
            'numeric string' => ['200'],
            'null' => [null],
        ];
    }

    #[DataProvider('inconsistentAmounts')]
    public function testPromisedCreditsCanBeReconciledIndependentlyOfPostedBalances(int|string|null $wrong): void
    {
        $s = new TransferScenario();
        $store = $s->players->store;
        $s->funds->topUp($s->request('waiting-credit', 200), $s->provider);
        self::assertSame(200, $store->read(RecordKind::Capacity, 'CHIP')['pending']);
        $audit = new LedgerAudit($store);
        $audit->verify();
        // In-memory drift fixture only. No ordinary application operation is claimed to cause this.
        $store->run(static function () use ($store, $wrong): void {
            $store->replace(RecordKind::Capacity, 'CHIP', ['pending' => $wrong]);
        });
        self::assertSame([], $store->scan(RecordKind::Journal));
        self::assertSame([], $s->provider->calls);
        $this->expectException(DomainException::class);
        $audit->verify();
    }

    public function testNoPromisesAllowAbsentOrZeroCapacityButNoOrphanCredit(): void
    {
        $store = (new TransferScenario())->players->store;
        $audit = new LedgerAudit($store);
        $audit->verify();
        $store->run(static function () use ($store): void {
            $store->insert(RecordKind::Capacity, 'CHIP', ['pending' => 0]);
        });
        $audit->verify();
        $store->run(static function () use ($store): void {
            $store->replace(RecordKind::Capacity, 'CHIP', ['pending' => 1]);
        });
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CHIP');
        $audit->verify();
    }

    public function testPositivePromiseRequiresACounterEvenWithoutAJournal(): void
    {
        $s = new TransferScenario();
        $store = $s->players->store;
        $operation = new TransferOperation($s->request('lost-counter', 1), Direction::TopUp);
        $store->run(static function () use ($store, $operation): void {
            $store->insert(RecordKind::Transfer, $operation->request->id->value, $operation->toArray());
        });
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Missing promised credit');
        (new LedgerAudit($store))->verify();
    }

    public static function invalidCredits(): array
    {
        return [
            'scalar amount' => [1],
            'quoted units' => [['asset_id' => 'CHIP', 'units' => '1']],
            'zero credit' => [['asset_id' => 'CHIP', 'units' => 0]],
        ];
    }

    #[DataProvider('invalidCredits')]
    public function testMalformedPromisesCannotBeSilentlyIgnored(int|array $amount): void
    {
        $s = new TransferScenario();
        $store = $s->players->store;
        $operation = new TransferOperation($s->request('invalid-credit', 1), Direction::TopUp);
        $record = $operation->toArray();
        $record['request']['amount'] = $amount;
        $store->run(static function () use ($store, $record): void {
            $store->insert(RecordKind::Transfer, 'invalid-credit', $record);
        });
        try {
            (new LedgerAudit($store))->verify();
            self::fail('Invalid pending credit was accepted.');
        } catch (DomainException $error) {
            self::assertStringContainsString('pending credit', $error->getMessage());
        }
        self::assertSame($record, $store->read(RecordKind::Transfer, 'invalid-credit'));
        self::assertSame([], $store->scan(RecordKind::Capacity));
        self::assertSame([], $s->provider->calls);
    }

    public static function unclassifiable(): array
    {
        return [
            'unknown status' => ['status', 'unknown'],
            'unknown direction' => ['direction', 'unknown'],
            'missing status' => ['status', null],
            'missing direction' => ['direction', null],
        ];
    }

    #[DataProvider('unclassifiable')]
    public function testUnclassifiableTransferFailsAudit(string $key, ?string $value): void
    {
        $s = new TransferScenario();
        $store = $s->players->store;
        $data = (new TransferOperation($s->request('corrupt', 1), Direction::TopUp))->toArray();
        if ($value === null) {
            unset($data[$key]);
        } else {
            $data[$key] = $value;
        }
        $store->run(static function () use ($store, $data): void {
            $store->insert(RecordKind::Transfer, 'corrupt', $data);
        });
        $this->expectException(DomainException::class);
        (new LedgerAudit($store))->verify();
    }

    public function testExcessIssuanceDuringRebuildIsAnAuditDiscrepancy(): void
    {
        $s = (new TransferScenario())->players;
        $s->credit($s->alice, PHP_INT_MAX);
        $entry = new JournalEntry(new OperationId('excess'), $s->chip, 'top-up', $s->clock->now(), [
            new LedgerLine(null, Bucket::Control, -2),
            new LedgerLine($s->bob, Bucket::Available, 2),
        ]);
        $s->store->run(static function () use ($s, $entry): void {
            $s->store->insert(RecordKind::Journal, 'excess', [
                'sequence' => 2,
                'entry' => $entry->toArray(),
                'fingerprint' => $entry->fingerprint(),
                'changes' => [],
            ]);
        });
        $this->expectException(DomainException::class);
        (new LedgerAudit($s->store))->verify();
    }

    public function testOnlyPendingTopUpsCountAndOneAssetCannotOffsetAnother(): void
    {
        $s = new TransferScenario();
        $store = $s->players->store;
        $issued = $s->request('issued', 1000);
        $s->funds->topUp($issued, $s->provider);
        self::assertSame(TransferStatus::Succeeded, $s->worker->dispatch($issued->id)->status);
        $failed = $s->request('declined', 50);
        $s->provider->behavior = 'failure';
        $s->funds->topUp($failed, $s->provider);
        self::assertSame(TransferStatus::Failed, $s->worker->dispatch($failed->id)->status);
        $s->funds->withdraw($s->request('debit', 100), $s->provider);
        $s->funds->topUp($s->request('a', 7), $s->provider);
        $s->funds->topUp($s->request('b', 13), $s->provider);
        $asset = new AssetId('12');
        $assets = new Assets([new AssetDefinition($asset, 1)]);
        $funds = new PlayerFundsService($store, $s->registry, $s->players->clock, $assets);
        $other = new TransferRequest(new OperationId('c'), $s->players->bob, new Amount($asset, 30), $s->provider->id());
        $funds->topUp($other, $s->provider);
        $audit = new LedgerAudit($store);
        $audit->verify();
        self::assertSame(20, $store->read(RecordKind::Capacity, 'CHIP')['pending']);
        self::assertSame(30, $store->read(RecordKind::Capacity, '12')['pending']);
        $store->run(static function () use ($store): void {
            $store->replace(RecordKind::Capacity, 'CHIP', ['pending' => 30]);
            $store->replace(RecordKind::Capacity, '12', ['pending' => 20]);
        });
        $this->expectException(DomainException::class);
        $audit->verify();
    }

    public function testMatchingCounterCannotHideExcessIssuance(): void
    {
        $s = new TransferScenario();
        $store = $s->players->store;
        $s->players->credit($s->players->alice, PHP_INT_MAX - 1);
        $s->funds->topUp($s->request('last-unit', 1), $s->provider);
        $audit = new LedgerAudit($store);
        $audit->verify();
        $operation = new TransferOperation($s->request('excess', 1), Direction::TopUp);
        $store->run(static function () use ($store, $operation): void {
            $store->insert(RecordKind::Transfer, $operation->request->id->value, $operation->toArray());
            $store->replace(RecordKind::Capacity, 'CHIP', ['pending' => 2]);
        });
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('asset issuance');
        $audit->verify();
    }

    public function testPendingAmountsCannotOverflowBeforeTheCounterComparison(): void
    {
        $s = new TransferScenario();
        $store = $s->players->store;
        $s->funds->topUp($s->request('maximum', PHP_INT_MAX), $s->provider);
        $audit = new LedgerAudit($store);
        $audit->verify();
        $operation = new TransferOperation($s->request('excess', 1), Direction::TopUp);
        $store->run(static function () use ($store, $operation): void {
            $store->insert(RecordKind::Transfer, $operation->request->id->value, $operation->toArray());
        });
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Invalid pending credit');
        $audit->verify();
    }
}
