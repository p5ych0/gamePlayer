<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use InvalidArgumentException;
use P5ych0\GamePlayer\Identity\ParticipationId;
use P5ych0\GamePlayer\Identity\PlayerId;
use P5ych0\GamePlayer\Identity\ReservationId;

final readonly class Payout
{
    public function __construct(public ReservationId $reservation, public PlayerId $player, public ParticipationId $participation,
        public Amount $initial, public Amount $returned, public ParticipationRole $role = ParticipationRole::Player)
    {
        $initial->positive();
        if ($initial->asset->value !== $returned->asset->value) {
            throw new InvalidArgumentException('A payout cannot convert the participation asset.');
        }
    }

    public function toArray(): array
    {
        return ['reservation_id' => $this->reservation->value, 'player_id' => $this->player->value,
            'participation_id' => $this->participation->value, 'initial' => $this->initial->toArray(),
            'returned' => $this->returned->toArray(), 'role' => $this->role->value];
    }
}
