<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\History;

use DomainException;
use OutOfBoundsException;
use P5ych0\GamePlayer\Funds\ReservationIndex;
use P5ych0\GamePlayer\Funds\ReservationState;
use P5ych0\GamePlayer\Funds\ReserveRepository;
use P5ych0\GamePlayer\Identity\PlayerId;
use P5ych0\GamePlayer\Identity\ReservationId;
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
        $settlementId = $settled['ledger_entries'][$start->buyIn->asset->value] ?? null;
        if ($settled['result']['engine'] !== $start->engine->toArray() || $settled['result']['match_id'] !== $start->matchId
            || $settled['result']['outcome'] !== $finish->outcome || $settled['result']['completed_at'] !== $finish->finishedAt
            || !in_array($settlementId, $finish->ledgerEntries, true)
        ) {
            throw new DomainException('Game history completion differs from the recorded final settlement.');
        }
        foreach ($settled['result']['payouts'] as $payout) {
            if ($payout['player_id'] === $start->player->value && $payout['participation_id'] === $start->participation->value
                && $payout['initial'] === $start->buyIn->toArray() && $payout['returned'] === $finish->returned->toArray()
            ) {
                $this->validateReferences($start, $finish, $payout['reservation_id'], $settlementId);

                return;
            }
        }

        throw new DomainException('The game-history payout does not belong to this participation.');
    }

    private function validateReferences(GameStart $start, GameFinish $finish, string $reservationId, string $settlementId): void
    {
        // The original reserve predates activation. Link it through the actual settled reservation.
        $reserve = (new ReserveRepository($this->store))->get(new ReservationId($reservationId));
        if ($reserve->state !== ReservationState::Settled || $reserve->matchId !== $start->matchId
            || $reserve->request->engine->toArray() !== $start->engine->toArray()
            || $reserve->request->player->value !== $start->player->value
            || $reserve->request->participation->value !== $start->participation->value
            || array_diff($finish->ledgerEntries, $reserve->ledgerEntries) !== []
        ) {
            throw new DomainException('History can reference only entries from its settled reservation.');
        }
        foreach ($finish->ledgerEntries as $id) {
            $journal = $this->store->read(RecordKind::Journal, $id) ?? throw new DomainException('Unknown game-history ledger reference.');
            $entry = $journal['entry'];
            $links = $entry['correlations'];
            $settlement = $id === $settlementId;
            if (!isset($journal['changes'][$start->player->value]) || $entry['asset_id'] !== $start->buyIn->asset->value
                || $entry['type'] !== ($settlement ? 'settlement' : 'reserve')
                || ($links['engine_id'] ?? null) !== $start->engine->engineId
                || ($links['instance_id'] ?? null) !== $start->engine->instanceId
                || ($links['match_id'] ?? null) !== ($settlement ? $start->matchId : null)
                || (!$settlement && ($links['reservation_id'] ?? null) !== $reservationId)
                || (!$settlement && ($links['participation_id'] ?? null) !== $start->participation->value)
            ) {
                throw new DomainException('The ledger reference belongs to another participation.');
            }
        }
    }

    public function page(PlayerContext $actor, PlayerId $player, HistoryQuery $query = new HistoryQuery()): HistoryPage
    {
        $actor->requireOwner($player);

        return $this->store->history(RecordKind::Game, $player, $query);
    }
}
