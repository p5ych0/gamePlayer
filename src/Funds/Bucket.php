<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

enum Bucket: string
{
    case Available = 'available';
    case Play = 'reserved_play';
    case Withdrawal = 'reserved_withdrawal';
    case Control = 'control';
}
