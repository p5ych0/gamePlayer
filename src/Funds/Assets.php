<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use InvalidArgumentException;
use OverflowException;

final readonly class Assets
{
    private array $definitions;

    /** @param list<AssetDefinition> $definitions */
    public function __construct(array $definitions = [new AssetDefinition(new AssetId('CHIP'), 2)])
    {
        $indexed = [];
        foreach ($definitions as $definition) {
            if (!$definition instanceof AssetDefinition || isset($indexed[$definition->id->value])) {
                throw new InvalidArgumentException('Asset definitions must be typed and unique.');
            }
            $indexed[$definition->id->value] = $definition;
        }
        $this->definitions = $indexed;
    }

    public function require(AssetId $asset): AssetDefinition
    {
        return $this->definitions[$asset->value] ?? throw new InvalidArgumentException('Unsupported asset.');
    }

    /** An unknown asset must never be silently archived. */
    public function canArchive(AssetId $asset): bool
    {
        return ($this->definitions[$asset->value] ?? null)?->withdrawable === false;
    }

    public function whole(AssetId $asset, int $whole): Amount
    {
        $precision = $this->require($asset)->unitsPerWhole;
        if ($whole < 0 || $whole > intdiv(PHP_INT_MAX, $precision)) {
            throw new OverflowException('The whole amount cannot be represented exactly.');
        }

        return new Amount($asset, $whole * $precision);
    }
}
