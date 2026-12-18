<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\History;

enum GameHistoryStatus: string
{
    case Started = 'started';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
