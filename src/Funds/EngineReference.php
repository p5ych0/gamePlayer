<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use P5ych0\GamePlayer\Identity\OperationId;

final readonly class EngineReference
{
    public function __construct(public string $engineId, public string $instanceId)
    {
        new OperationId($engineId);
        new OperationId($instanceId);
    }

    public function matchKey(string $matchId): string
    {
        new OperationId($matchId);

        return hash('sha256', json_encode([$this->engineId, $matchId], JSON_THROW_ON_ERROR));
    }

    public function toArray(): array
    {
        return ['engine_id' => $this->engineId, 'instance_id' => $this->instanceId];
    }
}
