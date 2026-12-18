<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Profile;

use InvalidArgumentException;
use P5ych0\GamePlayer\Funds\Balance;

final readonly class PrivateProfile
{
    public array $balances;

    public function __construct(public PublicProfile $profile, array $balances)
    {
        foreach ($balances as $balance) {
            if (!$balance instanceof Balance) {
                throw new InvalidArgumentException('Private profiles require typed balances.');
            }
        }
        $this->balances = array_map(static fn (Balance $balance): Balance => $balance, $balances);
    }

    public function toArray(): array
    {
        return ['profile' => $this->profile->toArray(), 'balances' => array_map(static fn (Balance $balance): array => $balance->toArray(), $this->balances)];
    }
}
