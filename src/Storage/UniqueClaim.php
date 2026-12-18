<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Storage;

use DomainException;

final readonly class UniqueClaim
{
    public function __construct(private PlayerStore $store)
    {
    }

    /** True is a new claim; false is an exact replay. */
    public function claim(string $scope, array $identity, string $fingerprint): bool
    {
        $key = hash('sha256', json_encode([$scope, $identity], JSON_THROW_ON_ERROR));
        $this->store->lock(RecordKind::Unique, [$key]);
        $existing = $this->store->read(RecordKind::Unique, $key);
        if ($existing !== null) {
            if ($existing['fingerprint'] !== $fingerprint) {
                throw new DomainException('A unique external reference or event ID was reused with different terms.');
            }

            return false;
        }
        $this->store->insert(RecordKind::Unique, $key, ['scope' => $scope, 'fingerprint' => $fingerprint]);

        return true;
    }
}
