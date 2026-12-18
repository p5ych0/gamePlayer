<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Action;

use InvalidArgumentException;
use P5ych0\GamePlayer\Funds\EngineReference;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Support\ScalarData;

final readonly class PlayerCommand
{
    public array $arguments;

    public function __construct(public OperationId $id, public EngineReference $target, public string $action,
        public int $expectedRevision, array $arguments = [])
    {
        if ($expectedRevision < 0) {
            throw new InvalidArgumentException('A command requires a nonnegative target revision.');
        }
        new PlayerAction($action, $action);
        $this->arguments = ScalarData::copy($arguments);
    }
}
