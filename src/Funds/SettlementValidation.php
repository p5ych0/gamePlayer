<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use DomainException;

final readonly class SettlementValidation
{
    public function require(MatchSettlement $settlement, array $active): void
    {
        $indexed = [];
        foreach ($active as $reserve) {
            $indexed[$reserve->request->id->value] = $reserve;
        }
        if (count($indexed) !== count($settlement->payouts)) {
            throw new DomainException('The final result omits or adds an active reservation.');
        }
        foreach ($settlement->payouts as $payout) {
            $reserve = $indexed[$payout->reservation->value] ?? throw new DomainException('Unknown payout reservation.');
            $request = $reserve->request;
            if ($reserve->state !== ReservationState::Active || $reserve->matchId !== $settlement->matchId
                || $request->engine->toArray() !== $settlement->engine->toArray() || $request->player->value !== $payout->player->value
                || $request->participation->value !== $payout->participation->value || $request->amount->toArray() !== $payout->initial->toArray()
                || $request->role !== $payout->role
            ) {
                throw new DomainException('Payout participant, contribution or engine context does not match its reservation.');
            }
        }
    }
}
