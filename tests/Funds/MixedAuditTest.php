<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Funds;

use P5ych0\GamePlayer\Funds\AssetDefinition;
use P5ych0\GamePlayer\Funds\AssetId;
use P5ych0\GamePlayer\Funds\Assets;
use P5ych0\GamePlayer\Funds\Accounts;
use P5ych0\GamePlayer\Funds\Bucket;
use P5ych0\GamePlayer\Funds\JournalEntry;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Funds\LedgerLine;
use P5ych0\GamePlayer\Funds\MoneyBook;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\TestCase;

final class MixedAuditTest extends TestCase
{
    public function testRepeatedCreditsAcrossAssetsAndSettlementRebuildExactly(): void
    {
        $s = new PlayerScenario();
        $assets = new Assets([new AssetDefinition($s->chip, 2), new AssetDefinition(new AssetId('TOKEN'), 1)]);
        $book = new MoneyBook($s->store, $assets);
        $accounts = new Accounts($s->store, $assets);
        foreach (['CHIP', 'TOKEN'] as $name) {
            $asset = new AssetId($name);
            foreach ([$s->alice, $s->bob] as $player) {
                for ($i = 0; $i < 10; ++$i) {
                    $book->post(new JournalEntry(new OperationId($name . '-' . $player->value . '-' . $i), $asset, 'credit', 1,
                        [new LedgerLine(null, Bucket::Control, -100), new LedgerLine($player, Bucket::Available, 100)]));
                }
                $book->post(new JournalEntry(new OperationId($name . '-reserve-' . $player->value), $asset, 'reserve', 1,
                    [new LedgerLine($player, Bucket::Available, -600), new LedgerLine($player, Bucket::Play, 600)]));
            }
            $book->post(new JournalEntry(new OperationId($name . '-settle'), $asset, 'settlement', 1,
                [new LedgerLine($s->alice, Bucket::Play, -600), new LedgerLine($s->bob, Bucket::Play, -600),
                    new LedgerLine($s->alice, Bucket::Available, 200), new LedgerLine($s->bob, Bucket::Available, 1000)]));
            self::assertSame(600, $accounts->balance($s->alice, $asset)->available->units);
            self::assertSame(1400, $accounts->balance($s->bob, $asset)->available->units);
        }
        (new LedgerAudit($s->store))->verify();
        self::assertCount(6, (new LedgerAudit($s->store))->rebuild());
    }
}
