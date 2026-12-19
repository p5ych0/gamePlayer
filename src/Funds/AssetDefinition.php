<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use InvalidArgumentException;

final readonly class AssetDefinition
{
    public function __construct(public AssetId $id, public int $unitsPerWhole, public bool $withdrawable = true)
    {
        if ($unitsPerWhole < 1 || $unitsPerWhole > 1000000000) {
            throw new InvalidArgumentException('An asset must declare its exact positive integer precision.');
        }
    }
}
