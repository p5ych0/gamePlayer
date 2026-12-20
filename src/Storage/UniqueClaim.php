<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Storage;

use DomainException;

final readonly class UniqueClaim
{
    public function __construct(private PlayerStore $store)
    {
    }

    /** Restore checks must use the same ordered JSON identity as the original claim. */
    public static function key(string $scope, array $identity): string
    {
        return hash('sha256', json_encode([$scope, $identity], JSON_THROW_ON_ERROR));
    }

    /** True is a new claim; false is an exact replay. */
    public function claim(string $scope, array $identity, string $fingerprint): bool
    {
        $key = self::key($scope, $identity);
        $this->store->lock(RecordKind::Unique, [$key]);
        $existing = $this->store->read(RecordKind::Unique, $key);
        if ($existing !== null) {
            if (($existing['scope'] ?? null) !== $scope || ($existing['fingerprint'] ?? null) !== $fingerprint) {
                throw new DomainException('A unique claim was reused with different terms in scope '.$scope.'.');
            }

            return false;
        }
        $this->store->insert(RecordKind::Unique, $key, ['scope' => $scope, 'fingerprint' => $fingerprint]);

        return true;
    }
}
