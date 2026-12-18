<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Funds;

use DomainException;
use P5ych0\GamePlayer\Funds\Bucket;
use P5ych0\GamePlayer\Funds\JournalEntry;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Funds\LedgerLine;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\TestCase;

final class LedgerTest extends TestCase
{
    public function testJournalIsBalancedReplayableAndCannotBeOverwritten(): void
    {
        $scenario = new PlayerScenario();
        $scenario->credit($scenario->alice);
        $scenario->credit($scenario->alice);
        self::assertSame(3000, $scenario->accounts->balance($scenario->alice, $scenario->chip)->available->units);
        self::assertCount(1, $scenario->store->scan(RecordKind::Journal));
        (new LedgerAudit($scenario->store))->verify();
        $this->expectException(DomainException::class);
        $scenario->store->run(function () use ($scenario): void {
            $scenario->store->replace(RecordKind::Journal, 'fixture-' . $scenario->alice->value, []);
        });
    }

    public function testCorrectionAppendsACompensatingEntryAndNeverRewritesTheOriginal(): void
    {
        $scenario = new PlayerScenario();
        $scenario->credit($scenario->alice);
        $original = new OperationId('fixture-' . $scenario->alice->value);
        $before = $scenario->store->read(RecordKind::Journal, $original->value);
        $scenario->book->compensate($original, new OperationId('correction-1'), $scenario->clock->now());
        self::assertSame(0, $scenario->accounts->balance($scenario->alice, $scenario->chip)->total()->units);
        self::assertSame($before, $scenario->store->read(RecordKind::Journal, $original->value));
        self::assertCount(2, $scenario->store->scan(RecordKind::Journal));
        (new LedgerAudit($scenario->store))->verify();
    }

    public function testDifferentRequestUnderAnExistingPostingIdAndNegativeBalanceFailAtomically(): void
    {
        $scenario = new PlayerScenario();
        $scenario->credit($scenario->alice);
        $before = $scenario->store->scan(RecordKind::Account);
        foreach (['fixture-' . $scenario->alice->value, 'withdraw-too-much'] as $id) {
            try {
                $scenario->book->post(new JournalEntry(new OperationId($id), $scenario->chip, 'withdraw', $scenario->clock->now(),
                    [new LedgerLine($scenario->alice, Bucket::Available, -3001), new LedgerLine(null, Bucket::Control, 3001)]));
                self::fail('Invalid posting was committed.');
            } catch (DomainException) {
                self::assertSame($before, $scenario->store->scan(RecordKind::Account));
                self::assertCount(1, $scenario->store->scan(RecordKind::Journal));
            }
        }
    }
}
