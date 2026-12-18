<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use P5ych0\GamePlayer\Identity\PlayerId;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;

final readonly class Accounts
{
    public function __construct(private PlayerStore $store, private Assets $assets = new Assets())
    {
    }

    public function balance(PlayerId $player, AssetId $asset): Balance
    {
        $this->assets->require($asset);
        $row = $this->store->read(RecordKind::Account, (new AccountKey($player, $asset))->value);

        return $row === null ? new Balance($asset) : new Balance($asset, $row['available'], $row['reserved_play'], $row['reserved_withdrawal']);
    }

    /** Account locks precede operation and reservation locks. */
    public function lock(array $players, AssetId $asset, bool $external = false): void
    {
        $keys = array_map(static fn (PlayerId $player): string => (new AccountKey($player, $asset))->value, $players);
        if ($external) {
            $keys[] = (new AccountKey(null, $asset))->value;
        }
        $keys = array_values(array_unique($keys));
        sort($keys, SORT_STRING);
        $this->store->lock(RecordKind::Account, $keys);
    }
}
