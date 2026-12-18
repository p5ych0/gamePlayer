<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Action;

use DomainException;
use InvalidArgumentException;
use P5ych0\GamePlayer\Profile\ProfileRepository;

final readonly class ActionService
{
    private array $handlers;
    private array $definitions;

    public function __construct(private ProfileRepository $profiles, array $handlers, private ActionPolicy $policy = new ProfileActionPolicy())
    {
        $indexed = $definitions = [];
        foreach ($handlers as $handler) {
            if (!$handler instanceof PlayerActionHandler || isset($indexed[$handler->action()->id])) {
                throw new InvalidArgumentException('Action handlers must have unique registered IDs.');
            }
            $definition = $handler->action();
            $indexed[$definition->id] = $handler;
            $definitions[$definition->id] = $definition;
        }
        $this->handlers = $indexed;
        $this->definitions = $definitions;
    }

    /** @return list<PlayerAction> */
    public function available(ActionContext $context): array
    {
        $profile = $this->profiles->get($context->actor->player);
        $actions = [];
        foreach ($this->handlers as $id => $handler) {
            if ($this->policy->allows($profile, $this->definitions[$id], $context) && $handler->available($context)) {
                $actions[] = $this->definitions[$id];
            }
        }

        return $actions;
    }

    public function execute(PlayerCommand $command, ActionContext $context): ActionResult
    {
        $profile = $this->profiles->get($context->actor->player);
        $handler = $this->handlers[$command->action] ?? throw new DomainException('Unknown player action.');
        if ($command->target->toArray() !== $context->target->reference()->toArray()
            || !$this->policy->allows($profile, $this->definitions[$command->action], $context) || !$handler->available($context)
        ) {
            throw new DomainException('The current profile, target or permissions prohibit this command.');
        }

        return $handler->execute($command, $context);
    }
}
