<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use InvalidArgumentException;
use P5ych0\GamePlayer\Identity\OperationId;

final readonly class MatchSettlement
{
    public array $payouts;

    /** @param list<Payout> $payouts */
    public function __construct(public EngineReference $engine, public string $matchId, public string $outcome,
        public int $completedAt, array $payouts)
    {
        new OperationId($matchId);
        new OperationId($outcome);
        if ($completedAt < 1 || $payouts === [] || !array_is_list($payouts)) {
            throw new InvalidArgumentException('A settlement needs a completion time and a complete payout list.');
        }
        $this->validatePayouts($payouts);
        $this->payouts = array_map(static fn (Payout $payout): Payout => $payout, $payouts);
    }

    private function validatePayouts(array $payouts): void
    {
        $initial = $returned = $reserves = $participants = $subjects = [];
        foreach ($payouts as $payout) {
            if (!$payout instanceof Payout || isset($reserves[$payout->reservation->value])
                || isset($participants[$payout->participation->value]) || isset($subjects[$payout->role->value . ':' . $payout->player->value])
            ) {
                throw new InvalidArgumentException('A settlement contains a duplicate or untyped participant.');
            }
            $reserves[$payout->reservation->value] = true;
            $participants[$payout->participation->value] = true;
            $subjects[$payout->role->value . ':' . $payout->player->value] = true;
            $asset = $payout->initial->asset->value;
            $initial[$asset] = IntegerMath::add($initial[$asset] ?? 0, $payout->initial->units);
            $returned[$asset] = IntegerMath::add($returned[$asset] ?? 0, $payout->returned->units);
        }
        if ($initial !== $returned) {
            throw new InvalidArgumentException('Player and house payouts must conserve the full supply of each asset.');
        }
    }

    public function toArray(): array
    {
        return ['engine' => $this->engine->toArray(), 'match_id' => $this->matchId, 'outcome' => $this->outcome,
            'completed_at' => $this->completedAt, 'payouts' => array_map(static fn (Payout $payout): array => $payout->toArray(), $this->payouts)];
    }

    public function fingerprint(): string
    {
        $value = $this->toArray();
        usort($value['payouts'], static fn (array $left, array $right): int => strcmp($left['reservation_id'], $right['reservation_id']));

        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }
}
