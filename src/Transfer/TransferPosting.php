<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use P5ych0\GamePlayer\Funds\Bucket;
use P5ych0\GamePlayer\Funds\JournalEntry;
use P5ych0\GamePlayer\Funds\LedgerLine;
use P5ych0\GamePlayer\Funds\LedgerReceipt;
use P5ych0\GamePlayer\Funds\MoneyBook;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Runtime\Clock;

final readonly class TransferPosting
{
    public function __construct(private MoneyBook $book, private Clock $clock)
    {
    }

    public function hold(TransferRequest $request): LedgerReceipt
    {
        return $this->post($request, 'withdrawal-hold', [new LedgerLine($request->player, Bucket::Available, -$request->amount->units),
            new LedgerLine($request->player, Bucket::Withdrawal, $request->amount->units)]);
    }

    public function finish(TransferResult $result): ?LedgerReceipt
    {
        $request = $result->request;
        if ($result->status === TransferStatus::Pending || ($result->direction === Direction::TopUp && $result->status === TransferStatus::Failed)) {
            return null;
        }
        $units = $request->amount->units;
        $lines = match (true) {
            $result->direction === Direction::TopUp => [new LedgerLine(null, Bucket::Control, -$units), new LedgerLine($request->player, Bucket::Available, $units)],
            $result->status === TransferStatus::Succeeded => [new LedgerLine($request->player, Bucket::Withdrawal, -$units), new LedgerLine(null, Bucket::Control, $units)],
            default => [new LedgerLine($request->player, Bucket::Withdrawal, -$units), new LedgerLine($request->player, Bucket::Available, $units)],
        };

        return $this->post($request, $result->direction->value . '-' . $result->status->value, $lines);
    }

    private function post(TransferRequest $request, string $type, array $lines): LedgerReceipt
    {
        $id = new OperationId('transfer-' . $type . '-' . hash('sha256', $request->id->value));

        return $this->book->post(new JournalEntry($id, $request->amount->asset, $type, $this->clock->now(), $lines,
            ['operation_id' => $request->id->value, 'provider_id' => $request->providerId]));
    }
}
