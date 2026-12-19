<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\History;

use InvalidArgumentException;
use P5ych0\GamePlayer\Identity\PlayerId;
use P5ych0\GamePlayer\Profile\PlayerContext;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;

final readonly class BalanceHistory
{
    public function __construct(private PlayerStore $store)
    {
    }

    public function page(PlayerContext $actor, PlayerId $player, HistoryQuery $query = new HistoryQuery()): HistoryPage
    {
        $actor->requireOwner($player);
        if ($query->profile !== null) {
            throw new InvalidArgumentException('Balance history filters use engine and match IDs; profile filters belong to game history.');
        }

        return $this->store->history(RecordKind::Journal, $player, $query);
    }
}
