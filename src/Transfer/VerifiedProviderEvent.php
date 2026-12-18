<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use P5ych0\GamePlayer\Identity\OperationId;

/** The host verifies the provider's signature/authentication before constructing this context. */
final readonly class VerifiedProviderEvent
{
    private function __construct(public string $providerId, public string $eventId)
    {
    }

    public static function authenticated(string $providerId, string $eventId): self
    {
        new OperationId($providerId);
        new OperationId($eventId);

        return new self($providerId, $eventId);
    }
}
