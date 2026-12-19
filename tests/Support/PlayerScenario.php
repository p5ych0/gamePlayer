<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Support;

use P5ych0\GamePlayer\Funds\Accounts;
use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Funds\AssetId;
use P5ych0\GamePlayer\Funds\Bucket;
use P5ych0\GamePlayer\Funds\EngineReference;
use P5ych0\GamePlayer\Funds\JournalEntry;
use P5ych0\GamePlayer\Funds\LedgerLine;
use P5ych0\GamePlayer\Funds\MoneyBook;
use P5ych0\GamePlayer\Funds\PlayRequest;
use P5ych0\GamePlayer\Funds\Reservations;
use P5ych0\GamePlayer\Funds\Settlements;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Identity\ParticipationId;
use P5ych0\GamePlayer\Identity\PlayerId;
use P5ych0\GamePlayer\Identity\ReservationId;
use P5ych0\GamePlayer\Profile\PlayerProfile;
use P5ych0\GamePlayer\Profile\ProfileRepository;
use P5ych0\GamePlayer\Storage\MemoryStore;

final readonly class PlayerScenario
{
    public MemoryStore $store;
    public TestClock $clock;
    public ProfileRepository $profiles;
    public MoneyBook $book;
    public Accounts $accounts;
    public Reservations $reserves;
    public Settlements $settlements;
    public PlayerId $alice;
    public PlayerId $bob;
    public AssetId $chip;

    public function __construct()
    {
        $this->store = new MemoryStore();
        $this->clock = new TestClock();
        $this->profiles = new ProfileRepository($this->store);
        $this->book = new MoneyBook($this->store);
        $this->accounts = new Accounts($this->store);
        $this->reserves = new Reservations($this->store, $this->clock);
        $this->settlements = new Settlements($this->store, clock: $this->clock);
        $this->alice = new PlayerId('123');
        $this->bob = new PlayerId('7d1f2f50-590a-40e6-baf1-258fbd0b1969');
        $this->chip = new AssetId('CHIP');
        $this->profiles->create(new PlayerProfile($this->alice, 'Alice'));
        $this->profiles->create(new PlayerProfile($this->bob, 'Bob'));
    }

    /** Direct ledger fixture; production funding enters through confirmed provider results. */
    public function credit(PlayerId $player, int $units = 3000): void
    {
        $this->book->post(new JournalEntry(new OperationId('fixture-' . $player->value), $this->chip, 'top-up', $this->clock->now(),
            [new LedgerLine(null, Bucket::Control, -$units), new LedgerLine($player, Bucket::Available, $units)]));
    }

    public function request(PlayerId $player, string $id, int $units = 1200, string $instance = 'table-1'): PlayRequest
    {
        return new PlayRequest(new ReservationId($id), $player, new EngineReference('cards', $instance), new ParticipationId('participation-' . $id),
            $id, new Amount($this->chip, $units), $this->clock->now() + 600);
    }
}
