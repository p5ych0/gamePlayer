<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use DomainException;
use InvalidArgumentException;
use P5ych0\GamePlayer\Funds\Assets;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Runtime\Clock;
use P5ych0\GamePlayer\Runtime\SystemClock;
use P5ych0\GamePlayer\Storage\PlayerStore;
use RuntimeException;

final readonly class TransferWorker
{
    private TransferOutbox $outbox;
    private TransferFinalizer $finalizer;

    public function __construct(private PlayerStore $store, private ProviderRegistry $providers,
        Clock $clock = new SystemClock(), Assets $assets = new Assets())
    {
        $this->outbox = new TransferOutbox($store, $clock);
        $this->finalizer = new TransferFinalizer($store, $providers, $clock, $assets);
    }

    public function dispatch(OperationId $id): OperationReceipt
    {
        if ($this->store->transaction()->active()) {
            throw new DomainException('Dispatch provider work only after the outer transaction has committed.');
        }
        $lease = $this->outbox->claim($id);
        if ($lease === null) {
            return (new TransferRepository($this->store))->get($id)->receipt();
        }
        $problem = $this->process($lease);
        $this->outbox->release($lease, $problem);

        return (new TransferRepository($this->store))->get($id)->receipt();
    }

    private function process(DeliveryLease $lease): ?string
    {
        try {
            $result = $this->deliver($lease);
        } catch (ProviderUnavailable) {
            return 'provider-unavailable';
        } catch (DomainException | InvalidArgumentException) {
            return 'provider-response-rejected';
        } catch (RuntimeException) {
            // A transport failure is an unknown outcome, never an automatic refusal.
            return 'provider-outcome-unknown';
        }
        try {
            $this->finalizer->confirm($result);
        } catch (DomainException) {
            return 'provider-response-rejected';
        }

        return null;
    }

    private function deliver(DeliveryLease $lease): TransferResult
    {
        $operation = $lease->operation;
        $provider = $this->providers->get($operation->request->providerId, $operation->direction);
        if ($lease->attempt === 1) {
            return $this->send($provider, $operation);
        }
        try {
            $result = $this->correlated($operation, $provider->status($operation->request->id));
            if ($result->status !== TransferStatus::Pending || !$provider->idempotent()) {
                return $result;
            }
        } catch (UnknownTransfer $error) {
            if (!$provider->idempotent()) {
                throw $error;
            }
        }

        return $this->send($provider, $operation);
    }

    private function send(TopUpProvider|WithdrawalProvider $provider, TransferOperation $operation): TransferResult
    {
        $result = $operation->direction === Direction::TopUp
            ? $provider->topUp($operation->request) : $provider->withdraw($operation->request);

        return $this->correlated($operation, $result);
    }

    private function correlated(TransferOperation $operation, TransferResult $result): TransferResult
    {
        if ($operation->request->fingerprint($operation->direction) !== $result->request->fingerprint($result->direction)) {
            throw new DomainException('The provider answered another transfer request.');
        }

        return $result;
    }
}
