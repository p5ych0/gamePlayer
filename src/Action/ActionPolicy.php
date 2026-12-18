<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Action;

use P5ych0\GamePlayer\Profile\PlayerProfile;

interface ActionPolicy
{
    public function allows(PlayerProfile $profile, PlayerAction $action, ActionContext $context): bool;
}
