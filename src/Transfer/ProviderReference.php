<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use P5ych0\GamePlayer\Identity\OperationId;

/** Stable claim terms shared by live confirmations and read-only reconciliation. */
final readonly class ProviderReference
{
    public const string SCOPE = 'provider-reference';

    public array $identity;
    public string $fingerprint;

    public function __construct(TransferRequest $request, Direction $direction, string $reference)
    {
        new OperationId($reference);
        $this->identity = [$request->providerId, $reference];
        $this->fingerprint = $request->fingerprint($direction);
    }
}
