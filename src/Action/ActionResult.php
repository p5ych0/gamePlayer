<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Action;

use P5ych0\GamePlayer\Support\ScalarData;

final readonly class ActionResult
{
    public array $view;

    public function __construct(public int $revision, array $view)
    {
        $this->view = ScalarData::copy($view);
    }
}
