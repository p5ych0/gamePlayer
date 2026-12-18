<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Identity\PlayerId;

final readonly class TransferRequest
{
    public function __construct(public OperationId $id, public PlayerId $player, public Amount $amount, public string $providerId)
    {
        $amount->positive();
        new OperationId($providerId);
    }

    public function toArray(): array
    {
        return ['operation_id' => $this->id->value, 'player_id' => $this->player->value, 'amount' => $this->amount->toArray(), 'provider_id' => $this->providerId];
    }

    public function fingerprint(Direction $direction): string
    {
        return hash('sha256', json_encode([$direction->value, $this->toArray()], JSON_THROW_ON_ERROR));
    }

    public static function fromArray(array $value): self
    {
        return new self(new OperationId($value['operation_id']), new PlayerId($value['player_id']), Amount::fromArray($value['amount']), $value['provider_id']);
    }
}
