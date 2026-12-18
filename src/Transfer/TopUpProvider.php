<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use P5ych0\GamePlayer\Identity\OperationId;

interface TopUpProvider extends ProviderIdentity
{
    public function topUp(TransferRequest $request): TransferResult;

    public function status(OperationId $id): TransferResult;
}
