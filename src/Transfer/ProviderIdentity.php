<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

interface ProviderIdentity
{
    public function id(): string;

    /** Whether submitting an operation ID again can never cause a second transfer. */
    public function idempotent(): bool;
}
