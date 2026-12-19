<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Support;

use DomainException;
use LogicException;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Transfer\Direction;
use P5ych0\GamePlayer\Transfer\ProviderUnavailable;
use P5ych0\GamePlayer\Transfer\TopUpProvider;
use P5ych0\GamePlayer\Transfer\TransferRequest;
use P5ych0\GamePlayer\Transfer\TransferResult;
use P5ych0\GamePlayer\Transfer\TransferStatus;
use P5ych0\GamePlayer\Transfer\UnknownTransfer;
use P5ych0\GamePlayer\Transfer\WithdrawalProvider;
use RuntimeException;

/** Simulates a remote provider, independently of local transaction rollback. */
final class ScriptedProvider implements TopUpProvider, WithdrawalProvider
{
    public array $calls = [];
    public int $effects = 0;
    public string $behavior = 'success';
    private array $results = [];

    public function __construct(private readonly PlayerStore $store, private readonly string $providerId = 'demo', private readonly bool $safeRetry = true)
    {
    }

    public function id(): string
    {
        return $this->providerId;
    }

    public function idempotent(): bool
    {
        return $this->safeRetry;
    }

    public function topUp(TransferRequest $request): TransferResult
    {
        return $this->execute($request, Direction::TopUp);
    }

    public function withdraw(TransferRequest $request): TransferResult
    {
        return $this->execute($request, Direction::Withdrawal);
    }

    private function execute(TransferRequest $request, Direction $direction): TransferResult
    {
        $this->requireCommitted();
        $this->calls[] = $direction->value;
        $existing = $this->results[$request->id->value] ?? null;
        if ($existing !== null && $this->safeRetry) {
            if ($existing->request->fingerprint($direction) !== $request->fingerprint($direction)) {
                throw new DomainException('Provider idempotency conflict.');
            }

            return $existing;
        }
        if ($this->behavior === 'timeout-before') {
            throw new RuntimeException('Connection lost before delivery.');
        }
        if ($this->behavior === 'unavailable') {
            throw new ProviderUnavailable('Service unavailable.');
        }
        $status = match ($this->behavior) {
            'failure' => TransferStatus::Failed,
            'pending' => TransferStatus::Pending,
            default => TransferStatus::Succeeded,
        };
        $result = new TransferResult($request, $direction, $status, 'provider-' . hash('sha256', $request->id->value));
        $this->results[$request->id->value] = $result;
        if ($status === TransferStatus::Succeeded) {
            ++$this->effects;
        }
        if ($this->behavior === 'timeout-after') {
            throw new RuntimeException('Response lost after execution.');
        }
        if ($this->behavior === 'malformed-after') {
            return new TransferResult($request, $direction, $status, str_repeat('x', 129));
        }

        return $result;
    }

    public function status(OperationId $id): TransferResult
    {
        $this->requireCommitted();
        $this->calls[] = 'status';

        return $this->results[$id->value] ?? throw new UnknownTransfer('No known transfer.');
    }

    public function resolve(OperationId $id, TransferStatus $status): TransferResult
    {
        $previous = $this->results[$id->value] ?? throw new UnknownTransfer();
        if ($status === TransferStatus::Succeeded && $previous->status !== $status) {
            ++$this->effects;
        }
        $result = new TransferResult($previous->request, $previous->direction, $status, $previous->providerRef);
        $this->results[$id->value] = $result;

        return $result;
    }

    private function requireCommitted(): void
    {
        if ($this->store->transaction()->active()) {
            throw new LogicException('Provider I/O ran inside a transaction.');
        }
    }
}
