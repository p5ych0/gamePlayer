<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use P5ych0\GamePlayer\Support\ScalarData;

final readonly class TransferOperation
{
    public array $ledgerEntries;

    public function __construct(public TransferRequest $request, public Direction $direction,
        public TransferStatus $status = TransferStatus::Pending, public ?string $providerRef = null, array $ledgerEntries = [])
    {
        $this->ledgerEntries = ScalarData::copy($ledgerEntries);
    }

    public function receipt(): OperationReceipt
    {
        return new OperationReceipt($this->request->id, $this->status, $this->ledgerEntries);
    }

    public function toArray(): array
    {
        return ['request' => $this->request->toArray(), 'direction' => $this->direction->value, 'status' => $this->status->value,
            'provider_ref' => $this->providerRef, 'ledger_entries' => $this->ledgerEntries];
    }

    public static function fromArray(array $value): self
    {
        return new self(TransferRequest::fromArray($value['request']), Direction::from($value['direction']), TransferStatus::from($value['status']),
            $value['provider_ref'], $value['ledger_entries']);
    }
}
