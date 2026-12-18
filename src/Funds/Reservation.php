<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use InvalidArgumentException;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Support\ScalarData;

final readonly class Reservation
{
    public array $ledgerEntries;

    public function __construct(public PlayRequest $request, public ReservationState $state = ReservationState::Held,
        public ?string $matchId = null, array $ledgerEntries = [])
    {
        $this->ledgerEntries = ScalarData::copy($ledgerEntries);
        if (in_array($state, [ReservationState::Active, ReservationState::Settled], true) !== ($matchId !== null)) {
            throw new InvalidArgumentException('Reservation state and active match disagree.');
        }
        if ($matchId !== null) {
            new OperationId($matchId);
        }
        foreach ($ledgerEntries as $entry) {
            new OperationId($entry);
        }
    }

    public function toArray(): array
    {
        return ['request' => $this->request->toArray(), 'state' => $this->state->value,
            'match_id' => $this->matchId, 'ledger_entries' => $this->ledgerEntries];
    }

    public static function fromArray(array $value): self
    {
        return new self(PlayRequest::fromArray($value['request']), ReservationState::from($value['state']), $value['match_id'], $value['ledger_entries']);
    }
}
