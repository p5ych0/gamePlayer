<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use RuntimeException;

/** The provider explicitly reports that it cannot find this stable operation ID. */
final class UnknownTransfer extends RuntimeException
{
}
