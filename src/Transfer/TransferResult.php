<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use P5ych0\GamePlayer\Identity\OperationId;

final readonly class TransferResult
{
    public function __construct(public TransferRequest $request, public Direction $direction,
        public TransferStatus $status, public ?string $providerRef = null)
    {
        if ($providerRef !== null) {
            new OperationId($providerRef);
        }
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode([$this->request->fingerprint($this->direction), $this->status->value, $this->providerRef], JSON_THROW_ON_ERROR));
    }
}
