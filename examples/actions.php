<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Examples;

use P5ych0\GamePlayer\Action\ActionService;
use P5ych0\GamePlayer\Action\PlayerAction;
use P5ych0\GamePlayer\Action\TargetActionHandler;
use P5ych0\GamePlayer\Profile\ProfileRepository;

/** The request supplies an authenticated ActionContext with its engine adapter. */
function playerActions(ProfileRepository $profiles): ActionService
{
    return new ActionService($profiles, [
        new TargetActionHandler(new PlayerAction('join', 'Join')),
        new TargetActionHandler(new PlayerAction('leave', 'Leave', requiresActiveProfile: false)),
        new TargetActionHandler(new PlayerAction('ready', 'Ready')),
        new TargetActionHandler(new PlayerAction('act', 'Play')),
        new TargetActionHandler(new PlayerAction('spin', 'Spin')),
    ]);
}
