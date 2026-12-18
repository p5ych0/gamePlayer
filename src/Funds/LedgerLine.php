<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use InvalidArgumentException;
use P5ych0\GamePlayer\Identity\PlayerId;

final readonly class LedgerLine
{
    public function __construct(public ?PlayerId $player, public Bucket $bucket, public int $delta)
    {
        if (($player === null) !== ($bucket === Bucket::Control) || $delta === 0 || $delta === PHP_INT_MIN) {
            throw new InvalidArgumentException('Journal lines need a nonzero exact delta and the correct account owner.');
        }
    }

    public function accountKey(AssetId $asset): string
    {
        return (new AccountKey($this->player, $asset))->value;
    }

    public function toArray(): array
    {
        return ['player_id' => $this->player?->value, 'bucket' => $this->bucket->value, 'delta' => $this->delta];
    }

    public static function fromArray(array $value): self
    {
        return new self($value['player_id'] === null ? null : new PlayerId($value['player_id']), Bucket::from($value['bucket']), $value['delta']);
    }
}
