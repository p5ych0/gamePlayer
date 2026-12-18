<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Action;

interface PlayerActionHandler
{
    public function action(): PlayerAction;

    public function available(ActionContext $context): bool;

    public function execute(PlayerCommand $command, ActionContext $context): ActionResult;
}
