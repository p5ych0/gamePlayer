<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Funds;

use DomainException;
use P5ych0\GamePlayer\Funds\JournalEntry;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Storage\MemoryStore;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RestoredJournalIdentityTest extends TestCase
{
    public static function changes(): array
    {
        return ['different storage key' => [true], 'duplicate sequence' => [false]];
    }

    #[DataProvider('changes')]
    public function testRestoreDistinguishesJournalIdentityFromBalanceEquality(bool $changeKey): void
    {
        $s = new PlayerScenario();
        $s->credit($s->alice, 100);
        $s->credit($s->bob, 200);
        (new LedgerAudit($s->store))->verify();
        $rows = $s->store->scan(RecordKind::Journal);
        self::assertCount(2, $rows);
        $first = array_key_first($rows);
        $last = array_key_last($rows);
        if ($changeKey) {
            $rows['restored-with-different-key'] = $rows[$last];
            unset($rows[$last]);
        } else {
            self::assertNotSame($rows[$first]['sequence'], $rows[$last]['sequence']);
            $rows[$last]['sequence'] = $rows[$first]['sequence'];
        }
        $restored = new MemoryStore();
        $restored->run(static function () use ($restored, $s, $rows): void {
            foreach ($s->store->scan(RecordKind::Account) as $key => $value) {
                $restored->insert(RecordKind::Account, (string) $key, $value);
            }
            foreach ($rows as $id => $value) {
                $restored->insert(RecordKind::Journal, (string) $id, $value);
            }
        });
        $this->expectException(DomainException::class);
        (new LedgerAudit($restored))->verify();
    }

    public function testDuplicatePostingWithValidFingerprintAndDifferentSequenceCannotBeRebuilt(): void
    {
        $s = new PlayerScenario();
        $s->credit($s->alice);
        $row = $s->store->read(RecordKind::Journal, 'fixture-123');
        $copy = $row;
        ++$copy['sequence'];
        $s->store->run(static function () use ($s, $copy): void {
            $s->store->insert(RecordKind::Journal, 'another-key', $copy);
        });
        $this->expectException(DomainException::class);
        (new LedgerAudit($s->store))->rebuild();
    }

    public static function invalidNumbers(): array
    {
        return [[0], [-1], [null], ['1'], [true], [1.5]];
    }

    #[DataProvider('invalidNumbers')]
    public function testSequenceIsStrictlyPositiveAndIntegral(mixed $sequence): void
    {
        $s = new PlayerScenario();
        $s->credit($s->alice);
        $rows = $s->store->scan(RecordKind::Journal);
        $id = array_key_first($rows);
        $row = $rows[$id];
        $row['sequence'] = $sequence;
        $store = new MemoryStore();
        $store->run(static function () use ($store, $id, $row): void {
            $store->insert(RecordKind::Journal, $id, $row);
        });
        $this->expectException(DomainException::class);
        (new LedgerAudit($store))->rebuild();
    }

    public function testDecimalIdsGapsAndIdempotentCorrectionSurviveVerification(): void
    {
        $s = new PlayerScenario();
        $s->credit($s->alice);
        $s->store->run(fn (): int => $s->store->nextSequence());
        $original = new OperationId('123');
        $correction = new OperationId('0123');
        $s->book->compensate(new OperationId('fixture-123'), $original, 101);
        $s->book->compensate($original, $correction, 102);
        $rows = $s->store->scan(RecordKind::Journal);
        $s->book->post(JournalEntry::fromArray($rows['fixture-123']['entry']));
        $s->book->compensate($original, $correction, 103);
        (new LedgerAudit($s->store))->verify();
        self::assertSame([1, 3, 4], array_column($rows, 'sequence'));
        self::assertSame($rows, $s->store->scan(RecordKind::Journal));
    }
}
