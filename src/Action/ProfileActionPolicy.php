<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Action;

use P5ych0\GamePlayer\Profile\PlayerProfile;
use P5ych0\GamePlayer\Profile\ProfileStatus;

final readonly class ProfileActionPolicy implements ActionPolicy
{
    public function allows(PlayerProfile $profile, PlayerAction $action, ActionContext $context): bool
    {
        return $profile->id->value === $context->actor->player->value
            && (!$action->requiresActiveProfile || $profile->status === ProfileStatus::Active);
    }
}
