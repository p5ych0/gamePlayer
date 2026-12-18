<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Examples;

use DomainException;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Transfer\Direction;
use P5ych0\GamePlayer\Transfer\TopUpProvider;
use P5ych0\GamePlayer\Transfer\TransferRequest;
use P5ych0\GamePlayer\Transfer\TransferResult;
use P5ych0\GamePlayer\Transfer\TransferStatus;
use P5ych0\GamePlayer\Transfer\UnknownTransfer;
use P5ych0\GamePlayer\Transfer\WithdrawalProvider;

/** A fake remote provider for this local example. It performs no external transfers. */
final class LocalProvider implements TopUpProvider, WithdrawalProvider
{
    private array $results = [];

    public function id(): string
    {
        return 'local-demo';
    }

    public function idempotent(): bool
    {
        return true;
    }

    public function topUp(TransferRequest $request): TransferResult
    {
        return $this->record($request, Direction::TopUp);
    }

    public function withdraw(TransferRequest $request): TransferResult
    {
        return $this->record($request, Direction::Withdrawal);
    }

    public function status(OperationId $id): TransferResult
    {
        return $this->results[$id->value] ?? throw new UnknownTransfer('No known demo transfer.');
    }

    private function record(TransferRequest $request, Direction $direction): TransferResult
    {
        $previous = $this->results[$request->id->value] ?? null;
        if ($previous !== null) {
            if ($previous->request->fingerprint($previous->direction) !== $request->fingerprint($direction)) {
                throw new DomainException('Conflicting demo request.');
            }

            return $previous;
        }
        $result = new TransferResult($request, $direction, TransferStatus::Succeeded, 'local-' . hash('sha256', $request->id->value));
        $this->results[$request->id->value] = $result;

        return $result;
    }
}
