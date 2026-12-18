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
        $records = [];
        foreach ($this->store->scan(RecordKind::Journal) as $journal) {
            $change = $journal['changes'][$player->value] ?? null;
            if ($change === null) {
                continue;
            }
            $entry = $journal['entry'];
            $records[] = ['timestamp' => $entry['timestamp'], 'utc' => gmdate('Y-m-d\TH:i:s\Z', $entry['timestamp']),
                'sequence' => $journal['sequence'], 'type' => $entry['type'], 'entry_id' => $entry['id'], 'asset_id' => $entry['asset_id'],
                'amount' => $change['amount'], 'deltas' => $change['deltas'], 'balance' => $change['balance'],
                'operation_id' => $entry['correlations']['operation_id'] ?? null, 'reservation_id' => $entry['correlations']['reservation_id'] ?? null,
                'engine_id' => $entry['correlations']['engine_id'] ?? null, 'match_id' => $entry['correlations']['match_id'] ?? null];
        }

        return (new HistoryPager())->page($records, $query);
    }
}
