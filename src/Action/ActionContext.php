<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Action;

use P5ych0\GamePlayer\Profile\PlayerContext;

final readonly class ActionContext
{
    public function __construct(public PlayerContext $actor, public ActionTarget $target)
    {
    }
}
