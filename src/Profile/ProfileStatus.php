<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Profile;

enum ProfileStatus: string
{
    case Active = 'active';
    case Blocked = 'blocked';
    case Closed = 'closed';
}
