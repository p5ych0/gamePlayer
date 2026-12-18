<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Profile;

use P5ych0\GamePlayer\Funds\Accounts;
use P5ych0\GamePlayer\Funds\AssetId;
use P5ych0\GamePlayer\Identity\PlayerId;

final readonly class ProfileViews
{
    public function __construct(private ProfileRepository $profiles, private Accounts $accounts)
    {
    }

    public function public(PlayerId $id): PublicProfile
    {
        return $this->profiles->get($id)->publicView();
    }

    public function private(PlayerContext $actor, PlayerId $id, array $assets): PrivateProfile
    {
        $actor->requireOwner($id);
        $balances = [];
        foreach ($assets as $asset) {
            $balances[] = $this->accounts->balance($id, new AssetId($asset));
        }

        return new PrivateProfile($this->public($id), $balances);
    }
}
