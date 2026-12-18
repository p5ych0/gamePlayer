<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

enum TransferStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
}
