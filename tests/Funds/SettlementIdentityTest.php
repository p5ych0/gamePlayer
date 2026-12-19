<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Funds;

use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Funds\AssetId;
use P5ych0\GamePlayer\Funds\EngineReference;
use P5ych0\GamePlayer\Funds\MatchSettlement;
use P5ych0\GamePlayer\Funds\ParticipationRole;
use P5ych0\GamePlayer\Funds\Payout;
use P5ych0\GamePlayer\Identity\ParticipationId;
use P5ych0\GamePlayer\Identity\PlayerId;
use P5ych0\GamePlayer\Identity\ReservationId;
use PHPUnit\Framework\TestCase;

final class SettlementIdentityTest extends TestCase
{
    private function payouts(string $change = ''): array
    {
        $rows = [];
        foreach (['CHIP', 'TOKEN'] as $a => $asset) {
            foreach ([800, 400] as $i => $units) {
                $id = $a . '-' . $i;
                $role = $a === 1 && $i === 1 ? ParticipationRole::House : ParticipationRole::Player;
                $first = $id === '0-0';
                $rows[] = new Payout(new ReservationId($id . ($first && $change === 'reserve' ? '-other' : '')),
                    new PlayerId($id . ($first && $change === 'player' ? '-other' : '')),
                    new ParticipationId($id . ($first && $change === 'participation' ? '-other' : '')),
                    new Amount(new AssetId($asset), 600),
                    new Amount(new AssetId($asset), $units + ($change === 'amount' ? ($i === 0 ? 1 : -1) : 0)),
                    $first && $change === 'role' ? ParticipationRole::House : $role);
            }
        }

        return $rows;
    }

    public function testMultipleAssetsAndHouseKeepEveryTermExceptPayoutOrder(): void
    {
        $engine = new EngineReference('cards', 'table');
        $original = new MatchSettlement($engine, 'match', 'finished', 123, $this->payouts());
        $reversed = new MatchSettlement($engine, 'match', 'finished', 123, array_reverse($this->payouts()));
        self::assertSame($original->fingerprint(), $reversed->fingerprint());
        self::assertNotSame($original->toArray(), $reversed->toArray());
        foreach (['amount', 'reserve', 'player', 'participation', 'role'] as $field) {
            $other = new MatchSettlement($engine, 'match', 'finished', 123, $this->payouts($field));
            self::assertNotSame($original->fingerprint(), $other->fingerprint(), $field);
        }
    }
}
