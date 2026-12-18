<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

enum ReservationState: string
{
    case Held = 'held';
    case Active = 'active';
    case Settled = 'settled';
    case Released = 'released';
    case Expired = 'expired';
}
