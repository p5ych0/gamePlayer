<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use OutOfBoundsException;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;

final readonly class TransferRepository
{
    public function __construct(private PlayerStore $store)
    {
    }

    public function find(OperationId $id): ?TransferOperation
    {
        $value = $this->store->read(RecordKind::Transfer, $id->value);

        return $value === null ? null : TransferOperation::fromArray($value);
    }

    public function get(OperationId $id): TransferOperation
    {
        return $this->find($id) ?? throw new OutOfBoundsException('Unknown transfer intent.');
    }

    public function save(TransferOperation $operation, bool $create = false): void
    {
        if ($create) {
            $this->store->insert(RecordKind::Transfer, $operation->request->id->value, $operation->toArray());
        } else {
            $this->store->replace(RecordKind::Transfer, $operation->request->id->value, $operation->toArray());
        }
    }
}
