<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use SensitiveParameter;

final readonly class DeliveryLease
{
    public function __construct(public TransferOperation $operation, #[SensitiveParameter] public string $token, public int $attempt)
    {
    }
}
