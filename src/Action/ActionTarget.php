<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Action;

use P5ych0\GamePlayer\Funds\EngineReference;
use P5ych0\GamePlayer\Profile\PlayerContext;

/** Implemented by a trusted adapter for any engine, without coupling the profile to it. */
interface ActionTarget
{
    public function reference(): EngineReference;

    public function allows(PlayerContext $actor, string $action): bool;

    /** Must recheck controller, target revision and engine state atomically. */
    public function execute(PlayerContext $actor, PlayerCommand $command): ActionResult;
}
