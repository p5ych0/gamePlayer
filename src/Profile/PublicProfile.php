<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Profile;

use P5ych0\GamePlayer\Identity\PlayerId;

final readonly class PublicProfile
{
    public function __construct(public PlayerId $id, public string $displayName, public ProfileStatus $status)
    {
    }

    public function toArray(): array
    {
        return ['id' => $this->id->value, 'display_name' => $this->displayName, 'status' => $this->status->value];
    }
}
