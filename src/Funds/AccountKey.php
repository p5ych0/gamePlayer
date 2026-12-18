<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use P5ych0\GamePlayer\Identity\PlayerId;

final readonly class AccountKey
{
    public string $value;

    public function __construct(?PlayerId $player, AssetId $asset)
    {
        $this->value = hash('sha256', json_encode([$player?->value, $asset->value], JSON_THROW_ON_ERROR));
    }
}
