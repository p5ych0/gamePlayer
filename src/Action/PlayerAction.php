<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Action;

use InvalidArgumentException;
use P5ych0\GamePlayer\Identity\OperationId;

final readonly class PlayerAction
{
    public function __construct(public string $id, public string $label, public bool $requiresActiveProfile = true)
    {
        if (preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/', $id) !== 1) {
            throw new InvalidArgumentException('Invalid registered player action ID.');
        }
        new OperationId($label);
    }
}
