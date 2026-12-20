<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use DomainException;
use P5ych0\GamePlayer\Identity\ReservationId;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Storage\UniqueClaim;

/** Match ownership is permanent. Seat and participation claims last only while open. */
final readonly class ReservationIndex
{
    public function __construct(private PlayerStore $store)
    {
    }

    public function bindMatch(EngineReference $engine, string $matchId): void
    {
        (new UniqueClaim($this->store))->claim('match-instance', [$engine->engineId, $matchId], $engine->instanceId);
    }

    public function claim(PlayRequest $request): void
    {
        $keys = self::keys($request);
        $this->store->lock(RecordKind::ReserveIndex, $keys);
        foreach ($keys as $key) {
            $existing = $this->store->read(RecordKind::ReserveIndex, $key);
            if ($existing !== null) {
                $reserve = (new ReserveRepository($this->store))->get(new ReservationId($existing['reservation_id']));
                if (in_array($reserve->state, [ReservationState::Held, ReservationState::Active], true)) {
                    throw new DomainException('An open reservation already owns this participation, player role or seat.');
                }
                $this->store->replace(RecordKind::ReserveIndex, $key, ['reservation_id' => $request->id->value]);
            } else {
                $this->store->insert(RecordKind::ReserveIndex, $key, ['reservation_id' => $request->id->value]);
            }
        }
    }

    public static function keys(PlayRequest $request): array
    {
        $identity = [$request->engine->engineId, $request->engine->instanceId];
        $values = [['participation', $request->participation->value], ['player', $request->player->value, $request->role->value]];
        if ($request->seatId !== null) {
            $values[] = ['seat', $request->seatId];
        }
        $keys = array_map(static fn (array $value): string => hash('sha256', json_encode([$identity, $value], JSON_THROW_ON_ERROR)), $values);
        sort($keys, SORT_STRING);

        return $keys;
    }
}
