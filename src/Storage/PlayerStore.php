<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Storage;

use Closure;
use P5ych0\GamePlayer\History\HistoryPage;
use P5ych0\GamePlayer\History\HistoryQuery;
use P5ych0\GamePlayer\Identity\ParticipationId;
use P5ych0\GamePlayer\Identity\PlayerId;

/** Data-only persistence SPI. Domain repositories own decoding and business validation. */
interface PlayerStore
{
    public function transaction(): Transaction;

    /** Run reads against one consistent snapshot; implementations reject unsafe nesting. */
    public function readSnapshot(Closure $operation): mixed;

    /** Locks include absent keys and last until the outer transaction ends. */
    public function lock(RecordKind $kind, array $keys): void;

    public function read(RecordKind $kind, string $key): ?array;

    public function insert(RecordKind $kind, string $key, array $data): void;

    public function replace(RecordKind $kind, string $key, array $data): void;

    /** @return array<string, array> */
    public function scan(RecordKind $kind): array;

    /** Use HistoryCursor::sortKey order for owner projections and exclusive continuation. */
    public function history(RecordKind $kind, PlayerId $player, HistoryQuery $query): HistoryPage;

    /** Include active reserves, unfinished game history and any other live engine participation. */
    public function hasActiveParticipation(PlayerId $player): bool;

    public function hasPendingTransfer(PlayerId $player): bool;

    /** @return list<array> All account rows of this owner across assets. */
    public function accountsOf(PlayerId $player): array;

    /** Settlement must see the complete match, including any inconsistent instance IDs. */
    public function activeReserves(string $engineId, string $matchId, ?ParticipationId $participation): array;

    /** @return list<string> Unleased due IDs in ready-time and bytewise ID order. */
    public function readyTransfers(int $now, int $limit): array;

    public function nextSequence(): int;
}
