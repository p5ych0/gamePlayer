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
        return $this->book->post(self::holdEntry($request, $this->clock->now()));
    }

    public function finish(TransferResult $result): ?LedgerReceipt
    {
        $entry = self::finishEntry($result, $this->clock->now());

        return $entry === null ? null : $this->book->post($entry);
    }

    /** The restore audit and live posting path must agree on identity, owner, asset and exact lines. */
    public static function holdEntry(TransferRequest $request, int $timestamp): JournalEntry
    {
        return self::entry($request, 'withdrawal-hold', $timestamp, [new LedgerLine($request->player, Bucket::Available, -$request->amount->units),
            new LedgerLine($request->player, Bucket::Withdrawal, $request->amount->units)]);
    }

    public static function finishEntry(TransferResult $result, int $timestamp): ?JournalEntry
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

        return self::entry($request, $result->direction->value . '-' . $result->status->value, $timestamp, $lines);
    }

    private static function entry(TransferRequest $request, string $type, int $timestamp, array $lines): JournalEntry
    {
        $id = new OperationId('transfer-' . $type . '-' . hash('sha256', $request->id->value));

        return new JournalEntry($id, $request->amount->asset, $type, $timestamp, $lines,
            ['operation_id' => $request->id->value, 'provider_id' => $request->providerId]);
    }
}
