<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Profile;

use DomainException;
use OutOfBoundsException;
use P5ych0\GamePlayer\Identity\PlayerId;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;

final readonly class ProfileRepository
{
    public function __construct(private PlayerStore $store)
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
            // New participation and reserve activation take this same profile lock.
            if ($status === ProfileStatus::Closed && $this->store->hasActiveParticipation($id)) {
                throw new DomainException('Complete outstanding games and their settlements before closing a profile.');
            }
            $this->store->replace(RecordKind::Profile, $id->value, (new PlayerProfile($id, $profile->displayName, $status))->toArray());
        });
    }
}
