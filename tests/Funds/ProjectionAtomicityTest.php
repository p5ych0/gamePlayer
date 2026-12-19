<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Funds;

use DomainException;
use P5ych0\GamePlayer\Funds\AssetId;
use P5ych0\GamePlayer\Funds\Bucket;
use P5ych0\GamePlayer\Funds\JournalEntry;
use P5ych0\GamePlayer\Funds\LedgerLine;
use P5ych0\GamePlayer\Funds\LedgerProjection;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Identity\PlayerId;
use PHPUnit\Framework\TestCase;

final class ProjectionAtomicityTest extends TestCase
{
    public function testCompletePostingIsValidatedBeforeAnyAccountIsChanged(): void
    {
        $projection = new LedgerProjection();
        $accounts = [];
        $asset = new AssetId('CHIP');
        $player = new PlayerId('one');
        $entry = new JournalEntry(new OperationId('credit'), $asset, 'credit', 1,
            [new LedgerLine(null, Bucket::Control, -10), new LedgerLine($player, Bucket::Available, 10)]);
        $projection->applyInPlace($accounts, $entry);
        $before = $accounts;
        $invalid = new JournalEntry(new OperationId('invalid'), $asset, 'debit', 1,
            [new LedgerLine(null, Bucket::Control, 11), new LedgerLine($player, Bucket::Available, -11)]);
        try {
            $projection->applyInPlace($accounts, $invalid);
            self::fail('Negative account accepted.');
        } catch (DomainException) {
            self::assertSame($before, $accounts);
        }
        $net = new JournalEntry(new OperationId('net'), $asset, 'move', 1,
            [new LedgerLine($player, Bucket::Available, -20), new LedgerLine($player, Bucket::Available, 20)]);
        $projection->applyInPlace($accounts, $net);
        self::assertSame($before, $accounts);
    }
}
