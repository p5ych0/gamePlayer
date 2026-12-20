<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Funds;

use DomainException;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Runtime\Clock;
use P5ych0\GamePlayer\Runtime\SystemClock;
use P5ych0\GamePlayer\Storage\PlayerStore;
use P5ych0\GamePlayer\Storage\RecordKind;

final readonly class Settlements
{
    private ReserveRepository $reserves;
    private MoneyBook $book;

    public function __construct(private PlayerStore $store, private Assets $assets = new Assets(),
        private Clock $clock = new SystemClock())
    {
        $this->reserves = new ReserveRepository($store);
        $this->book = new MoneyBook($store, $assets);
    }

    public function settle(MatchSettlement $settlement): SettlementReceipt
    {
        return $this->store->transaction()->run(function () use ($settlement): SettlementReceipt {
            $key = $settlement->engine->matchKey($settlement->matchId);
            $this->lock($settlement, $key);
            $saved = $this->store->read(RecordKind::Settlement, $key);
            if ($saved !== null) {
                if ($saved['fingerprint'] !== $settlement->fingerprint()) {
                    throw new DomainException('This match was settled using a different final result.');
                }

                return new SettlementReceipt($settlement->engine->engineId, $settlement->matchId, $saved['ledger_entries']);
            }
            $active = $this->reserves->activeMatch($settlement->engine, $settlement->matchId);
            (new SettlementValidation())->require($settlement, $active);
            $entries = $this->post($settlement);
            foreach ($active as $reserve) {
                $entryId = $entries[$reserve->request->amount->asset->value];
                $this->reserves->save(new Reservation($reserve->request, ReservationState::Settled, $settlement->matchId,
                    [...$reserve->ledgerEntries, $entryId]));
            }
            $this->store->insert(RecordKind::Settlement, $key, ['fingerprint' => $settlement->fingerprint(),
                'result' => $settlement->toArray(), 'ledger_entries' => $entries]);

            return new SettlementReceipt($settlement->engine->engineId, $settlement->matchId, $entries);
        });
    }

    private function lock(MatchSettlement $settlement, string $key): void
    {
        $accounts = $reserves = $owners = [];
        foreach ($settlement->payouts as $payout) {
            $this->assets->require($payout->initial->asset);
            $accounts[] = (new AccountKey($payout->player, $payout->initial->asset))->value;
            $reserves[] = $payout->reservation->value;
            $owners[] = $payout->player->value;
        }
        $accounts = array_values(array_unique($accounts));
        sort($accounts, SORT_STRING);
        sort($reserves, SORT_STRING);
        $this->store->lock(RecordKind::Account, $accounts);
        $this->store->lock(RecordKind::Settlement, [$key]);
        $this->store->lock(RecordKind::Reserve, $reserves);
        sort($owners, SORT_STRING);
        $this->store->lock(RecordKind::Profile, array_unique($owners));
    }

    private function post(MatchSettlement $settlement): array
    {
        $entries = [];
        foreach (self::postings($settlement, $this->clock->now()) as $asset => $posting) {
            $entries[$asset] = $this->book->post($posting)->entryId->value;
        }

        return $entries;
    }

    public static function postings(MatchSettlement $settlement, int $postedAt): array
    {
        $key = $settlement->engine->matchKey($settlement->matchId);
        $groups = [];
        foreach ($settlement->payouts as $payout) {
            $asset = $payout->initial->asset->value;
            $groups[$asset][] = new LedgerLine($payout->player, Bucket::Play, -$payout->initial->units);
            if ($payout->returned->units > 0) {
                $groups[$asset][] = new LedgerLine($payout->player, Bucket::Available, $payout->returned->units);
            }
        }
        $entries = [];
        foreach ($groups as $asset => $lines) {
            $id = new OperationId('settlement-' . hash('sha256', $key . ':' . $asset));
            $entries[$asset] = new JournalEntry($id, new AssetId((string) $asset), 'settlement', $postedAt, $lines,
                ['engine_id' => $settlement->engine->engineId, 'instance_id' => $settlement->engine->instanceId, 'match_id' => $settlement->matchId]);
        }

        return $entries;
    }
}
