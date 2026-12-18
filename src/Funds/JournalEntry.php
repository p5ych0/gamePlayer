<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use InvalidArgumentException;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Support\ScalarData;

final readonly class JournalEntry
{
    public array $correlations;
    public array $lines;

    /** @param list<LedgerLine> $lines */
    public function __construct(public OperationId $id, public AssetId $asset, public string $type,
        public int $timestamp, array $lines, array $correlations = [])
    {
        $this->correlations = ScalarData::copy($correlations);
        if ($timestamp < 1 || $type === '' || !array_is_list($lines) || count($lines) < 2) {
            throw new InvalidArgumentException('An entry needs a timestamp, type and balanced journal lines.');
        }
        $positive = $negative = 0;
        $copy = [];
        foreach ($lines as $line) {
            if (!$line instanceof LedgerLine) {
                throw new InvalidArgumentException('Expected a typed journal line.');
            }
            $copy[] = $line;
            if ($line->delta > 0) {
                $positive = IntegerMath::add($positive, $line->delta);
            } else {
                $negative = IntegerMath::add($negative, -$line->delta);
            }
        }
        if ($positive !== $negative) {
            throw new InvalidArgumentException('Every journal entry must balance within its asset.');
        }
        $this->lines = $copy;
    }

    public function toArray(): array
    {
        return ['id' => $this->id->value, 'asset_id' => $this->asset->value, 'type' => $this->type, 'timestamp' => $this->timestamp,
            'lines' => array_map(static fn (LedgerLine $line): array => $line->toArray(), $this->lines), 'correlations' => $this->correlations];
    }

    public function fingerprint(): string
    {
        $value = $this->toArray();
        unset($value['timestamp']);

        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }

    public static function fromArray(array $value): self
    {
        return new self(new OperationId($value['id']), new AssetId($value['asset_id']), $value['type'], $value['timestamp'],
            array_map(LedgerLine::fromArray(...), $value['lines']), $value['correlations']);
    }
}
