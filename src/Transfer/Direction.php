<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

enum Direction: string
{
    case TopUp = 'top-up';
    case Withdrawal = 'withdrawal';
}
