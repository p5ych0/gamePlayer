<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use DomainException;
use P5ych0\GamePlayer\Funds\Accounts;
use P5ych0\GamePlayer\Funds\Assets;
use P5ych0\GamePlayer\Funds\CreditCapacity;
use P5ych0\GamePlayer\Funds\MoneyBook;
use P5ych0\GamePlayer\Runtime\Clock;
use P5ych0\GamePlayer\Runtime\SystemClock;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Storage\UniqueClaim;

final readonly class TransferFinalizer
{
    private TransferRepository $operations;
    private Accounts $accounts;
    private TransferPosting $postings;
    private TransferLog $log;

    public function __construct(private PlayerStore $store, private ProviderRegistry $providers,
        private Clock $clock = new SystemClock(), Assets $assets = new Assets())
    {
        $this->operations = new TransferRepository($store);
        $this->accounts = new Accounts($store, $assets);
        $this->postings = new TransferPosting(new MoneyBook($store, $assets), $clock);
        $this->log = new TransferLog($store, $clock);
    }

    /** Direct responses or authenticated provider events only. */
    public function confirm(TransferResult $result, ?VerifiedProviderEvent $event = null): OperationReceipt
    {
        $this->providers->get($result->request->providerId, $result->direction);

        return $this->store->transaction()->run(function () use ($result, $event): OperationReceipt {
            $request = $result->request;
            $this->accounts->lock([$request->player], $request->amount->asset, true);
            $this->store->lock(RecordKind::Transfer, [$request->id->value]);
            $operation = $this->operations->get($request->id);
            if ($operation->request->fingerprint($operation->direction) !== $request->fingerprint($result->direction)
                || ($event !== null && $event->providerId !== $request->providerId)
                || ($operation->status === TransferStatus::Pending && $operation->providerRef !== null
                    && $result->providerRef !== null && $operation->providerRef !== $result->providerRef)
            ) {
                throw new DomainException('Provider response correlation does not match the transfer intent.');
            }
            $claims = new UniqueClaim($this->store);
            if ($event !== null && !$claims->claim('provider-event', [$event->providerId, $event->eventId], $result->fingerprint())) {
                return $operation->receipt();
            }
            if ($operation->status !== TransferStatus::Pending) {
                $this->recordLate($operation, $result);

                return $operation->receipt();
            }
            if ($result->providerRef !== null) {
                $reference = new ProviderReference($request, $result->direction, $result->providerRef);
                $claims->claim(ProviderReference::SCOPE, $reference->identity, $reference->fingerprint);
            }

            return $this->apply($operation, $result);
        });
    }

    private function recordLate(TransferOperation $operation, TransferResult $result): void
    {
        $referenceChanged = $result->providerRef !== null && $operation->providerRef !== $result->providerRef;
        if ($operation->status !== $result->status || $referenceChanged) {
            $this->log->append($operation->request->id, 'contradictory-late-result',
                ['recorded' => $operation->status->value, 'received' => $result->status->value, 'provider_ref' => $result->providerRef], true);
        }
    }

    private function apply(TransferOperation $operation, TransferResult $result): OperationReceipt
    {
        if ($result->direction === Direction::TopUp && $result->status !== TransferStatus::Pending) {
            (new CreditCapacity($this->store))->release($result->request->amount);
        }
        $entry = $this->postings->finish($result);
        $entries = $operation->ledgerEntries;
        if ($entry !== null) {
            $entries[] = $entry->entryId->value;
        }
        $updated = new TransferOperation($operation->request, $operation->direction, $result->status, $result->providerRef ?? $operation->providerRef, $entries);
        $this->operations->save($updated);
        $this->log->append($operation->request->id, 'provider-result', ['status' => $result->status->value]);
        if ($result->status !== TransferStatus::Pending) {
            $outbox = $this->store->read(RecordKind::Outbox, $operation->request->id->value) ?? throw new DomainException('Missing durable transfer work.');
            $outbox['complete'] = true;
            $this->store->replace(RecordKind::Outbox, $operation->request->id->value, $outbox);
        }

        return $updated->receipt();
    }
}
