<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use InvalidArgumentException;

final readonly class Amount
{
    public function __construct(public AssetId $asset, public int $units)
    {
        if ($units < 0) {
            throw new InvalidArgumentException('An amount cannot be negative.');
        }
    }

    public function positive(): self
    {
        if ($this->units === 0) {
            throw new InvalidArgumentException('This operation requires a positive amount.');
        }

        return $this;
    }

    public function plus(self $other): self
    {
        if ($this->asset->value !== $other->asset->value) {
            throw new InvalidArgumentException('Implicit asset conversion is forbidden.');
        }

        return new self($this->asset, IntegerMath::add($this->units, $other->units));
    }

    public function toArray(): array
    {
        return ['asset_id' => $this->asset->value, 'units' => $this->units];
    }

    public static function fromArray(array $value): self
    {
        if (array_diff(array_keys($value), ['asset_id', 'units']) !== [] || count($value) !== 2
            || !is_string($value['asset_id'] ?? null) || !is_int($value['units'] ?? null)
        ) {
            throw new InvalidArgumentException('An exact amount requires an asset ID and integer units.');
        }

        return new self(new AssetId($value['asset_id']), $value['units']);
    }
}
