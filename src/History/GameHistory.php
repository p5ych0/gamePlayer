<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\History;

use DomainException;
use OutOfBoundsException;
use P5ych0\GamePlayer\Funds\ReserveRepository;
use P5ych0\GamePlayer\Identity\PlayerId;
use P5ych0\GamePlayer\Profile\PlayerContext;
use P5ych0\GamePlayer\Profile\ProfileRepository;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;

final readonly class GameHistory
{
    public function __construct(private PlayerStore $store)
    {
    }

    public function start(GameStart $start): void
    {
        $this->store->transaction()->run(function () use ($start): void {
            $this->store->lock(RecordKind::Game, [$start->key()]);
            $existing = $this->store->read(RecordKind::Game, $start->key());
            if ($existing !== null) {
                if ($existing['start'] !== $start->toArray()) {
                    throw new DomainException('A match/player history key was reused with another participation.');
                }

                return;
            }
            $this->store->lock(RecordKind::Profile, [$start->player->value]);
            (new ProfileRepository($this->store))->get($start->player)->requireActive();
            $this->validateStart($start);
            $this->store->insert(RecordKind::Game, $start->key(), ['sequence' => $this->store->nextSequence(), 'start' => $start->toArray(), 'finish' => null]);
        });
    }

    public function finish(GameStart $start, GameFinish $finish): void
    {
        $this->store->transaction()->run(function () use ($start, $finish): void {
            $this->store->lock(RecordKind::Game, [$start->key()]);
            $record = $this->store->read(RecordKind::Game, $start->key()) ?? throw new OutOfBoundsException('Unknown game participation.');
            if ($record['start'] !== $start->toArray() || ($record['finish'] !== null && $record['finish'] !== $finish->toArray())) {
                throw new DomainException('Game completion does not match its recorded participation or prior result.');
            }
            if ($record['finish'] !== null) {
                return;
            }
            $this->validateFinish($start, $finish);
            $record['finish'] = $finish->toArray();
            $this->store->replace(RecordKind::Game, $start->key(), $record);
        });
    }

    private function validateFinish(GameStart $start, GameFinish $finish): void
    {
        if ($finish->finishedAt < $start->startedAt || (($start->buyIn === null) !== ($finish->returned === null))
            || $start->buyIn?->asset->value !== $finish->returned?->asset->value
            || ($start->buyIn === null && $finish->ledgerEntries !== [])
        ) {
            throw new DomainException('Game result timeline or financial mode differs from its start.');
        }
        if ($start->buyIn !== null) {
            $this->validatePaidResult($start, $finish);
        }
        foreach ($finish->ledgerEntries as $id) {
            $journal = $this->store->read(RecordKind::Journal, $id) ?? throw new DomainException('Unknown game-history ledger reference.');
            $correlations = $journal['entry']['correlations'];
            if (!isset($journal['changes'][$start->player->value]) || ($correlations['engine_id'] ?? null) !== $start->engine->engineId
                || ($correlations['instance_id'] ?? null) !== $start->engine->instanceId
                || (isset($correlations['match_id']) && $correlations['match_id'] !== $start->matchId)
            ) {
                throw new DomainException('The ledger reference belongs to another participation.');
            }
        }
    }

    private function validateStart(GameStart $start): void
    {
        if ($start->buyIn === null) {
            return;
        }
        foreach ((new ReserveRepository($this->store))->activeMatch($start->engine, $start->matchId) as $reserve) {
            if ($reserve->request->player->value === $start->player->value
                && $reserve->request->participation->value === $start->participation->value
                && $reserve->request->engine->toArray() === $start->engine->toArray()
                && $reserve->request->amount->toArray() === $start->buyIn->toArray()
            ) {
                return;
            }
        }

        throw new DomainException('A funded game-history start requires its activated participation.');
    }

    private function validatePaidResult(GameStart $start, GameFinish $finish): void
    {
        $settled = $this->store->read(RecordKind::Settlement, $start->engine->matchKey($start->matchId))
            ?? throw new DomainException('Record funded game completion in the same transaction as final settlement.');
        if ($settled['result']['outcome'] !== $finish->outcome || $settled['result']['completed_at'] !== $finish->finishedAt
            || !in_array($settled['ledger_entries'][$start->buyIn->asset->value], $finish->ledgerEntries, true)
        ) {
            throw new DomainException('Game history completion differs from the recorded final settlement.');
        }
        foreach ($settled['result']['payouts'] as $payout) {
            if ($payout['player_id'] === $start->player->value && $payout['participation_id'] === $start->participation->value
                && $payout['initial'] === $start->buyIn->toArray() && $payout['returned'] === $finish->returned->toArray()
            ) {
                return;
            }
        }

        throw new DomainException('The game-history payout does not belong to this participation.');
    }

    public function page(PlayerContext $actor, PlayerId $player, HistoryQuery $query = new HistoryQuery()): HistoryPage
    {
        $actor->requireOwner($player);
        $records = [];
        foreach ($this->store->scan(RecordKind::Game) as $record) {
            if ($record['start']['player_id'] === $player->value) {
                $records[] = $this->project($record);
            }
        }

        return (new HistoryPager())->page($records, $query);
    }

    private function project(array $record): array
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
