<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\History;

use InvalidArgumentException;
use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Funds\EngineReference;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Identity\ParticipationId;
use P5ych0\GamePlayer\Identity\PlayerId;

final readonly class GameStart
{
    public function __construct(public EngineReference $engine, public string $matchId, public string $profile,
        public PlayerId $player, public ParticipationId $participation, public int $startedAt, public ?Amount $buyIn = null,
        public ?string $lobbyId = null, public ?string $roomId = null, public ?string $itemId = null)
    {
        foreach ([$matchId, $profile, $lobbyId, $roomId, $itemId] as $id) {
            if ($id !== null) {
                new OperationId($id);
            }
        }
        $buyIn?->positive();
        if ($startedAt < 1) {
            throw new InvalidArgumentException('A participation requires a start timestamp.');
        }
    }

    public function key(): string
    {
        return hash('sha256', json_encode([$this->engine->engineId, $this->matchId, $this->player->value], JSON_THROW_ON_ERROR));
    }

    public function toArray(): array
    {
        return ['engine' => $this->engine->toArray(), 'match_id' => $this->matchId, 'profile' => $this->profile,
            'player_id' => $this->player->value, 'participation_id' => $this->participation->value, 'started_at' => $this->startedAt,
            'buy_in' => $this->buyIn?->toArray(), 'lobby_id' => $this->lobbyId, 'room_id' => $this->roomId, 'item_id' => $this->itemId];
    }
}
