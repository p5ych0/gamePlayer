<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use InvalidArgumentException;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Identity\ParticipationId;
use P5ych0\GamePlayer\Identity\PlayerId;
use P5ych0\GamePlayer\Identity\ReservationId;

final readonly class PlayRequest
{
    public function __construct(public ReservationId $id, public PlayerId $player, public EngineReference $engine,
        public ParticipationId $participation, public ?string $seatId, public Amount $amount, public int $expiresAt,
        public ParticipationRole $role = ParticipationRole::Player)
    {
        $amount->positive();
        if ($seatId !== null) {
            new OperationId($seatId);
        }
        if ($expiresAt < 1) {
            throw new InvalidArgumentException('A play hold requires an expiry.');
        }
    }

    public function toArray(): array
    {
        return ['id' => $this->id->value, 'player_id' => $this->player->value, 'engine' => $this->engine->toArray(),
            'participation_id' => $this->participation->value, 'seat_id' => $this->seatId, 'amount' => $this->amount->toArray(),
            'expires_at' => $this->expiresAt, 'role' => $this->role->value];
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode($this->toArray(), JSON_THROW_ON_ERROR));
    }

    public static function fromArray(array $value): self
    {
        return new self(new ReservationId($value['id']), new PlayerId($value['player_id']),
            new EngineReference($value['engine']['engine_id'], $value['engine']['instance_id']), new ParticipationId($value['participation_id']),
            $value['seat_id'], Amount::fromArray($value['amount']), $value['expires_at'], ParticipationRole::from($value['role']));
    }
}
