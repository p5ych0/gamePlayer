<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use DomainException;
use InvalidArgumentException;
use P5ych0\GamePlayer\Identity\OperationId;

/** Trusted host objects only. Serialized requests carry IDs, never classes or URLs. */
final readonly class ProviderRegistry
{
    private array $providers;

    public function __construct(ProviderIdentity ...$providers)
    {
        $indexed = [];
        foreach ($providers as $provider) {
            new OperationId($provider->id());
            if (isset($indexed[$provider->id()])) {
                throw new InvalidArgumentException('Duplicate provider ID.');
            }
            $indexed[$provider->id()] = $provider;
        }
        $this->providers = $indexed;
    }

    public function get(string $id, Direction $direction): TopUpProvider|WithdrawalProvider
    {
        $provider = $this->providers[$id] ?? throw new DomainException('Unknown provider.');
        if (($direction === Direction::TopUp && !$provider instanceof TopUpProvider)
            || ($direction === Direction::Withdrawal && !$provider instanceof WithdrawalProvider)
        ) {
            throw new DomainException('The provider does not support this transfer direction.');
        }

        return $provider;
    }

    public function requireRegistered(ProviderIdentity $provider, TransferRequest $request, Direction $direction): void
    {
        if ($this->get($request->providerId, $direction) !== $provider) {
            throw new DomainException('Use the trusted provider registered for this request.');
        }
    }
}
