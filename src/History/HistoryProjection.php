<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\History;

use P5ych0\GamePlayer\Storage\RecordKind;

/** Build only the fields visible to each owner, even for a multi-party journal entry. */
final readonly class HistoryProjection
{
    public function rows(RecordKind $kind, array $record): array
    {
        if ($kind === RecordKind::Game) {
            return [$record['start']['player_id'] => $this->game($record)];
        }
        $rows = [];
        if ($kind === RecordKind::Journal) {
            foreach ($record['changes'] as $player => $change) {
                $rows[$player] = $this->movement($record, $change);
            }
        }

        return $rows;
    }

    private function movement(array $journal, array $change): array
    {
        $entry = $journal['entry'];

        return ['timestamp' => $entry['timestamp'], 'utc' => gmdate('Y-m-d\TH:i:s\Z', $entry['timestamp']),
            'sequence' => $journal['sequence'], 'type' => $entry['type'], 'entry_id' => $entry['id'], 'asset_id' => $entry['asset_id'],
            'correction_of' => $entry['correlations']['correction_of'] ?? null,
            'amount' => $change['amount'], 'deltas' => $change['deltas'], 'balance' => $change['balance'],
            'operation_id' => $entry['correlations']['operation_id'] ?? null, 'reservation_id' => $entry['correlations']['reservation_id'] ?? null,
            'engine_id' => $entry['correlations']['engine_id'] ?? null, 'match_id' => $entry['correlations']['match_id'] ?? null];
    }

    private function game(array $record): array
    {
        $start = $record['start'];
        $finish = $record['finish'];
        $buyIn = $start['buy_in'];
        $returned = $finish['returned'] ?? null;

        return ['timestamp' => $start['started_at'], 'sequence' => $record['sequence'], 'started_utc' => gmdate('Y-m-d\TH:i:s\Z', $start['started_at']),
            'finished_utc' => $finish === null ? null : gmdate('Y-m-d\TH:i:s\Z', $finish['finished_at']), 'engine_id' => $start['engine']['engine_id'],
            'instance_id' => $start['engine']['instance_id'], 'match_id' => $start['match_id'], 'profile' => $start['profile'],
            'lobby_id' => $start['lobby_id'], 'room_id' => $start['room_id'], 'item_id' => $start['item_id'],
            'type' => $finish['status'] ?? GameHistoryStatus::Started->value, 'outcome' => $finish['outcome'] ?? null,
            'scores' => $finish['scores'] ?? [], 'buy_in' => $buyIn, 'returned' => $returned, 'asset_id' => $buyIn['asset_id'] ?? null,
            'net_units' => $returned === null ? null : $returned['units'] - $buyIn['units'], 'ledger_entries' => $finish['ledger_entries'] ?? []];
    }
}
