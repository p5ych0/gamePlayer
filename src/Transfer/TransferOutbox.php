<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use DomainException;
use P5ych0\GamePlayer\Funds\IntegerMath;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Runtime\Clock;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;

final readonly class TransferOutbox
{
    public function __construct(private PlayerStore $store, private Clock $clock)
    {
    }

    public function claim(OperationId $id): ?DeliveryLease
    {
        return $this->store->transaction()->run(function () use ($id): ?DeliveryLease {
            $this->store->lock(RecordKind::Transfer, [$id->value]);
            $this->store->lock(RecordKind::Outbox, [$id->value]);
            $operation = (new TransferRepository($this->store))->get($id);
            $work = $this->store->read(RecordKind::Outbox, $id->value) ?? throw new DomainException('Missing transfer work.');
            if ($operation->status !== TransferStatus::Pending || $work['complete'] || $work['due_at'] > $this->clock->now()
                || $work['lease_until'] > $this->clock->now()
            ) {
                return null;
            }
            $work['attempts'] = IntegerMath::add($work['attempts'], 1);
            $work['lease_token'] = bin2hex(random_bytes(16));
            $work['lease_until'] = IntegerMath::add($this->clock->now(), 120);
            $this->store->replace(RecordKind::Outbox, $id->value, $work);
            (new TransferLog($this->store, $this->clock))->append($id, $work['attempts'] === 1 ? 'dispatching' : 'reconciling', ['attempt' => $work['attempts']]);

            return new DeliveryLease($operation, $work['lease_token'], $work['attempts']);
        });
    }

    public function release(DeliveryLease $lease, ?string $problem = null): void
    {
        $this->store->transaction()->run(function () use ($lease, $problem): void {
            $id = $lease->operation->request->id;
            $this->store->lock(RecordKind::Transfer, [$id->value]);
            $this->store->lock(RecordKind::Outbox, [$id->value]);
            $work = $this->store->read(RecordKind::Outbox, $id->value) ?? throw new DomainException('Missing transfer work.');
            if ($work['lease_token'] !== $lease->token) {
                return;
            }
            $work['lease_token'] = null;
            $work['lease_until'] = 0;
            $work['due_at'] = IntegerMath::add($this->clock->now(), 30);
            $this->store->replace(RecordKind::Outbox, $id->value, $work);
            if ($problem !== null) {
                (new TransferLog($this->store, $this->clock))->append($id, $problem, ['attempt' => $lease->attempt], true);
            }
        });
    }

    /** Polling returns IDs only, without a provider or profile object in a worker queue. */
    public function due(): array
    {
        $ids = [];
        foreach ($this->store->scan(RecordKind::Outbox) as $work) {
            if (!$work['complete'] && $work['due_at'] <= $this->clock->now() && $work['lease_until'] <= $this->clock->now()) {
                $ids[] = new OperationId($work['operation_id']);
            }
        }

        return $ids;
    }
}
