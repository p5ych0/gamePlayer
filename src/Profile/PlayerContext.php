<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Profile;

use DomainException;
use P5ych0\GamePlayer\Identity\PlayerId;

/** Created by a trusted authentication adapter, never hydrated from command arguments. */
final readonly class PlayerContext
{
    public function __construct(public PlayerId $player, public string $controllerId)
    {
        new PlayerId($controllerId);
    }

    public function requireOwner(PlayerId $owner): void
    {
        if ($this->player->value !== $owner->value) {
            throw new DomainException('Private profile data belongs to another player.');
        }
    }
}
