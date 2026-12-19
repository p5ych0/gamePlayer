<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Transfer;

use DomainException;
use P5ych0\GamePlayer\Funds\Accounts;
use P5ych0\GamePlayer\Funds\AssetId;
use P5ych0\GamePlayer\Funds\Assets;
use P5ych0\GamePlayer\Funds\Balance;
use P5ych0\GamePlayer\Funds\CreditCapacity;
use P5ych0\GamePlayer\Funds\MoneyBook;
use P5ych0\GamePlayer\Identity\PlayerId;
use P5ych0\GamePlayer\Profile\ProfileRepository;
use P5ych0\GamePlayer\Runtime\Clock;
use P5ych0\GamePlayer\Runtime\SystemClock;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;

/** Trusted application accounting API; expose private balances only through owner authorization. */
final readonly class PlayerFundsService implements PlayerFunds
{
    private Accounts $accounts;
    private TransferRepository $operations;
    private TransferPosting $postings;

    public function __construct(private PlayerStore $store, private ProviderRegistry $providers,
        private Clock $clock = new SystemClock(), private Assets $assets = new Assets())
    {
        $this->accounts = new Accounts($store, $assets);
        $this->operations = new TransferRepository($store);
        $this->postings = new TransferPosting(new MoneyBook($store, $assets), $clock);
    }

    public function topUp(TransferRequest $request, TopUpProvider $provider): OperationReceipt
    {
        $this->providers->requireRegistered($provider, $request, Direction::TopUp);

        return $this->intent($request, Direction::TopUp);
    }

    public function withdraw(TransferRequest $request, WithdrawalProvider $provider): OperationReceipt
    {
        $this->providers->requireRegistered($provider, $request, Direction::Withdrawal);

        return $this->intent($request, Direction::Withdrawal);
    }

    public function balance(PlayerId $player, AssetId $asset): Balance
    {
        (new ProfileRepository($this->store))->get($player);

        return $this->accounts->balance($player, $asset);
    }

    private function intent(TransferRequest $request, Direction $direction): OperationReceipt
    {
        $asset = $this->assets->require($request->amount->asset);
        if ($direction === Direction::Withdrawal && !$asset->withdrawable) {
            throw new DomainException('This asset cannot be withdrawn.');
        }

        return $this->store->transaction()->run(function () use ($request, $direction): OperationReceipt {
            $this->accounts->lock([$request->player], $request->amount->asset, true);
            $this->store->lock(RecordKind::Transfer, [$request->id->value]);
            $existing = $this->operations->find($request->id);
            if ($existing !== null) {
                if ($existing->request->fingerprint($existing->direction) !== $request->fingerprint($direction)) {
                    throw new DomainException('The transfer operation ID was reused with another request.');
                }

                return $existing->receipt();
            }
            $this->store->lock(RecordKind::Profile, [$request->player->value]);
            (new ProfileRepository($this->store))->get($request->player)->requireActive();
            if ($direction === Direction::TopUp) {
                (new CreditCapacity($this->store))->reserve($request->amount);
            }
            $entries = $direction === Direction::Withdrawal ? [$this->postings->hold($request)->entryId->value] : [];
            $operation = new TransferOperation($request, $direction, ledgerEntries: $entries);
            $this->operations->save($operation, true);
            $this->store->insert(RecordKind::Outbox, $request->id->value, ['operation_id' => $request->id->value,
                'due_at' => $this->clock->now(), 'attempts' => 0, 'lease_token' => null, 'lease_until' => 0, 'complete' => false]);
            (new TransferLog($this->store, $this->clock))->append($request->id, 'intent-created', ['direction' => $direction->value]);

            return $operation->receipt();
        });
    }
}
