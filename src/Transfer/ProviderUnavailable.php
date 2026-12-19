<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use RuntimeException;

/** This attempt could not reach the service. Earlier attempts may have succeeded. */
final class ProviderUnavailable extends RuntimeException
{
}
