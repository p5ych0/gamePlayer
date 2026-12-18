<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use P5ych0\GamePlayer\Funds\AssetId;
use P5ych0\GamePlayer\Funds\Balance;
use P5ych0\GamePlayer\Identity\PlayerId;

interface PlayerFunds
{
    public function topUp(TransferRequest $request, TopUpProvider $provider): OperationReceipt;

    public function withdraw(TransferRequest $request, WithdrawalProvider $provider): OperationReceipt;

    public function balance(PlayerId $player, AssetId $asset): Balance;
}
