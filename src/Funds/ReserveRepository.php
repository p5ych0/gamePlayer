<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use OutOfBoundsException;
use P5ych0\GamePlayer\Identity\ReservationId;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;

final readonly class ReserveRepository
{
    public function __construct(private PlayerStore $store)
    {
    }

    public function find(ReservationId $id): ?Reservation
    {
        $row = $this->store->read(RecordKind::Reserve, $id->value);

        return $row === null ? null : Reservation::fromArray($row);
    }

    public function get(ReservationId $id): Reservation
    {
        return $this->find($id) ?? throw new OutOfBoundsException('Unknown play reservation.');
    }

    public function save(Reservation $reserve, bool $create = false): void
    {
        if ($create) {
            $this->store->insert(RecordKind::Reserve, $reserve->request->id->value, $reserve->toArray());
        } else {
            $this->store->replace(RecordKind::Reserve, $reserve->request->id->value, $reserve->toArray());
        }
    }

    public function activeMatch(EngineReference $engine, string $matchId): array
    {
        $reserves = [];
        foreach ($this->store->scan(RecordKind::Reserve) as $value) {
            $reserve = Reservation::fromArray($value);
            if ($reserve->state === ReservationState::Active && $reserve->matchId === $matchId
                && $reserve->request->engine->engineId === $engine->engineId
            ) {
                $reserves[] = $reserve;
            }
        }

        return $reserves;
    }
}
