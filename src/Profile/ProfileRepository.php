<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Profile;

use DomainException;
use OutOfBoundsException;
use P5ych0\GamePlayer\Funds\AssetId;
use P5ych0\GamePlayer\Funds\Assets;
use P5ych0\GamePlayer\Identity\PlayerId;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;

final readonly class ProfileRepository
{
    public function __construct(private PlayerStore $store, private Assets $assets = new Assets())
    {
    }

    public function create(PlayerProfile $profile): void
    {
        $this->store->transaction()->run(function () use ($profile): void {
            $this->store->lock(RecordKind::Profile, [$profile->id->value]);
            $this->store->insert(RecordKind::Profile, $profile->id->value, $profile->toArray());
        });
    }

    public function get(PlayerId $id): PlayerProfile
    {
        return PlayerProfile::fromArray($this->store->read(RecordKind::Profile, $id->value) ?? throw new OutOfBoundsException('Unknown profile.'));
    }

    /** Administrative host operation. It does not erase balances or reservations. */
    public function changeStatus(PlayerId $id, ProfileStatus $status): void
    {
        $this->store->transaction()->run(function () use ($id, $status): void {
            $this->store->lock(RecordKind::Profile, [$id->value]);
            $profile = $this->get($id);
            if ($profile->status === $status) {
                return;
            }
            if ($profile->status === ProfileStatus::Closed) {
                throw new DomainException('A closed profile cannot be reopened.');
            }
            if ($status === ProfileStatus::Closed) {
                $this->requireSettled($id);
            }
            $this->store->replace(RecordKind::Profile, $id->value, (new PlayerProfile($id, $profile->displayName, $status))->toArray());
        });
    }

    /** All admissions, transfer intents and postings take this same profile lock. */
    private function requireSettled(PlayerId $id): void
    {
        if ($this->store->hasActiveParticipation($id)) {
            throw new DomainException('Complete outstanding games and their settlements before closing a profile.');
        }
        if ($this->store->hasPendingTransfer($id)) {
            throw new DomainException('Resolve pending transfers before closing a profile.');
        }
        foreach ($this->store->accountsOf($id) as $account) {
            if ($account['reserved_play'] !== 0 || $account['reserved_withdrawal'] !== 0) {
                throw new DomainException('Resolve all holds before closing a profile.');
            }
            if ($account['available'] !== 0 && !$this->assets->canArchive(new AssetId($account['asset_id']))) {
                throw new DomainException('Settle each withdrawable balance before closing a profile.');
            }
        }
    }
}
