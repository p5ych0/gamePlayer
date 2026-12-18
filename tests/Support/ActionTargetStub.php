<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Support;

use DomainException;
use P5ych0\GamePlayer\Action\ActionResult;
use P5ych0\GamePlayer\Action\ActionTarget;
use P5ych0\GamePlayer\Action\PlayerCommand;
use P5ych0\GamePlayer\Funds\EngineReference;
use P5ych0\GamePlayer\Profile\PlayerContext;

final class ActionTargetStub implements ActionTarget
{
    public int $revision = 0;
    public array $permitted = ['join', 'leave', 'ready', 'act', 'spin'];
    public string $controller = 'current';

    public function __construct(private readonly EngineReference $engine)
    {
    }

    public function reference(): EngineReference
    {
        return $this->engine;
    }

    public function allows(PlayerContext $actor, string $action): bool
    {
        return $actor->controllerId === $this->controller && in_array($action, $this->permitted, true);
    }

    public function execute(PlayerContext $actor, PlayerCommand $command): ActionResult
    {
        if (!$this->allows($actor, $command->action) || $command->expectedRevision !== $this->revision) {
            throw new DomainException('Controller, permission or revision changed.');
        }
        ++$this->revision;

        return new ActionResult($this->revision, ['action' => $command->action, 'player' => $actor->player->value]);
    }
}
