<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\History;

use DomainException;
use OutOfBoundsException;
use P5ych0\GamePlayer\Funds\ReservationIndex;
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
            $this->store->lock(RecordKind::Profile, [$start->player->value]);
            $this->store->lock(RecordKind::Game, [$start->key()]);
            $existing = $this->store->read(RecordKind::Game, $start->key());
            if ($existing !== null) {
                if ($existing['start'] !== $start->toArray()) {
                    throw new DomainException('A match/player history key was reused with another participation.');
                }

                return;
            }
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
            (new ReservationIndex($this->store))->bindMatch($start->engine, $start->matchId);

            return;
        }
        $reserves = new ReserveRepository($this->store);
        foreach ($reserves->activeMatch($start->engine, $start->matchId, $start->participation) as $reserve) {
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

        return $this->store->history(RecordKind::Game, $player, $query);
    }
}
