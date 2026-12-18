<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Action;

use DomainException;

final readonly class TargetActionHandler implements PlayerActionHandler
{
    public function __construct(private PlayerAction $definition)
    {
    }

    public function action(): PlayerAction
    {
        return $this->definition;
    }

    public function available(ActionContext $context): bool
    {
        return $context->target->allows($context->actor, $this->definition->id);
    }

    public function execute(PlayerCommand $command, ActionContext $context): ActionResult
    {
        if ($command->action !== $this->definition->id || !$this->available($context)) {
            throw new DomainException('The engine no longer permits this player action.');
        }

        return $context->target->execute($context->actor, $command);
    }
}
