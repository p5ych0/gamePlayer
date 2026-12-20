<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use DomainException;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Identity\ReservationId;
use P5ych0\GamePlayer\Profile\ProfileRepository;
use P5ych0\GamePlayer\Runtime\Clock;
use P5ych0\GamePlayer\Runtime\SystemClock;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;

final readonly class Reservations
{
    private ReserveRepository $repository;
    private Accounts $accounts;
    private MoneyBook $book;

    public function __construct(private PlayerStore $store, private Clock $clock = new SystemClock(), private Assets $assets = new Assets())
    {
        $this->repository = new ReserveRepository($store);
        $this->accounts = new Accounts($store, $assets);
        $this->book = new MoneyBook($store, $assets);
    }

    public function reserve(PlayRequest $request): Reservation
    {
        $this->assets->require($request->amount->asset);

        return $this->store->transaction()->run(function () use ($request): Reservation {
            $this->accounts->lock([$request->player], $request->amount->asset);
            $this->store->lock(RecordKind::Reserve, [$request->id->value]);
            $existing = $this->repository->find($request->id);
            if ($existing !== null) {
                $this->requireSame($existing, $request);

                return $existing;
            }
            $this->store->lock(RecordKind::Profile, [$request->player->value]);
            (new ProfileRepository($this->store))->get($request->player)->requireActive();
            if ($request->expiresAt <= $this->clock->now()) {
                throw new DomainException('The requested hold has already expired.');
            }
            (new ReservationIndex($this->store))->claim($request);
            $entry = $this->move($request, Bucket::Available, Bucket::Play, 'reserve');
            $reserve = new Reservation($request, ledgerEntries: [$entry->entryId->value]);
            $this->repository->save($reserve, true);

            return $reserve;
        });
    }

    public function activate(PlayRequest $request, string $matchId): Reservation
    {
        return $this->store->transaction()->run(function () use ($request, $matchId): Reservation {
            $this->accounts->lock([$request->player], $request->amount->asset);
            $key = $request->engine->matchKey($matchId);
            $this->store->lock(RecordKind::Settlement, [$key]);
            $this->store->lock(RecordKind::Reserve, [$request->id->value]);
            $reserve = $this->repository->get($request->id);
            $this->requireSame($reserve, $request);
            if ($reserve->state === ReservationState::Active && $reserve->matchId === $matchId) {
                return $reserve;
            }
            $this->store->lock(RecordKind::Profile, [$request->player->value]);
            (new ProfileRepository($this->store))->get($request->player)->requireActive();
            if ($reserve->state !== ReservationState::Held || $request->expiresAt <= $this->clock->now()
                || $this->store->read(RecordKind::Settlement, $key) !== null
            ) {
                throw new DomainException('The hold is not eligible for this new match.');
            }
            (new ReservationIndex($this->store))->bindMatch($request->engine, $matchId);
            $active = new Reservation($request, ReservationState::Active, $matchId, $reserve->ledgerEntries);
            $this->repository->save($active);

            return $active;
        });
    }

    public function release(ReservationId $id, bool $expired = false): Reservation
    {
        $request = $this->repository->get($id)->request;

        return $this->store->transaction()->run(function () use ($request, $expired): Reservation {
            $this->accounts->lock([$request->player], $request->amount->asset);
            $this->store->lock(RecordKind::Reserve, [$request->id->value]);
            $reserve = $this->repository->get($request->id);
            if (in_array($reserve->state, [ReservationState::Released, ReservationState::Expired], true)) {
                return $reserve;
            }
            if ($reserve->state !== ReservationState::Held || ($expired && $request->expiresAt > $this->clock->now())) {
                throw new DomainException('Only an eligible waiting hold can be released or expired.');
            }
            $entry = $this->move($request, Bucket::Play, Bucket::Available, $expired ? 'expire' : 'release');
            $released = new Reservation($request, $expired ? ReservationState::Expired : ReservationState::Released,
                ledgerEntries: [...$reserve->ledgerEntries, $entry->entryId->value]);
            $this->repository->save($released);

            return $released;
        });
    }

    private function move(PlayRequest $request, Bucket $from, Bucket $to, string $kind): LedgerReceipt
    {
        return $this->book->post(self::movement($request, $from, $to, $kind, $this->clock->now()));
    }

    public static function movement(PlayRequest $request, Bucket $from, Bucket $to, string $kind, int $timestamp): JournalEntry
    {
        $id = new OperationId($kind . '-' . hash('sha256', $request->id->value));

        return new JournalEntry($id, $request->amount->asset, $kind, $timestamp,
            [new LedgerLine($request->player, $from, -$request->amount->units), new LedgerLine($request->player, $to, $request->amount->units)],
            ['reservation_id' => $request->id->value, 'engine_id' => $request->engine->engineId,
                'instance_id' => $request->engine->instanceId, 'participation_id' => $request->participation->value]);
    }

    private function requireSame(Reservation $reserve, PlayRequest $request): void
    {
        if ($reserve->request->fingerprint() !== $request->fingerprint()) {
            throw new DomainException('The reservation ID was reused with different participation terms.');
        }
    }
}
