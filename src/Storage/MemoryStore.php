<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Storage;

use Closure;
use DomainException;
use OverflowException;
use P5ych0\GamePlayer\Funds\ReservationState;
use P5ych0\GamePlayer\History\HistoryPage;
use P5ych0\GamePlayer\History\HistoryPager;
use P5ych0\GamePlayer\History\HistoryProjection;
use P5ych0\GamePlayer\History\HistoryQuery;
use P5ych0\GamePlayer\Identity\ParticipationId;
use P5ych0\GamePlayer\Identity\PlayerId;
use P5ych0\GamePlayer\Support\ScalarData;
use P5ych0\GamePlayer\Transfer\TransferStatus;
use Throwable;

/** Per-application in-memory adapter; no globals and no distributed locking claim. */
final class MemoryStore implements PlayerStore, Transaction
{
    private array $records = [];
    private int $sequence = 0;
    private int $depth = 0;
    private int $readOnly = 0;
    private ?string $owner = null;

    public function transaction(): self
    {
        return $this;
    }

    public function readSnapshot(Closure $operation): mixed
    {
        return $this->run(function () use ($operation): mixed {
            ++$this->readOnly;
            try {
                return $operation();
            } finally {
                --$this->readOnly;
            }
        });
    }

    public function active(): bool
    {
        return $this->depth > 0;
    }

    private function requireOwner(bool $write = false): void
    {
        if (($this->active() && (new ExecutionOwner())->current() !== $this->owner) || ($write && (!$this->active() || $this->readOnly > 0))) {
            throw new DomainException('A write needs its own active transaction; another coroutine cannot access it.');
        }
    }

    public function run(Closure $operation): mixed
    {
        $this->requireOwner();
        $checkpoint = [$this->records, $this->sequence];
        $this->owner = (new ExecutionOwner())->current();
        ++$this->depth;
        try {
            return $operation();
        } catch (Throwable $error) {
            [$this->records, $this->sequence] = $checkpoint;
            throw $error;
        } finally {
            --$this->depth;
            if (!$this->active()) {
                $this->owner = null;
            }
        }
    }

    public function lock(RecordKind $kind, array $keys): void
    {
        $this->requireOwner(true);
    }

    public function read(RecordKind $kind, string $key): ?array
    {
        $this->requireOwner();
        $value = $this->records[$kind->value][$key] ?? null;

        return $value === null ? null : json_decode($value, true, 64, JSON_THROW_ON_ERROR);
    }

    public function insert(RecordKind $kind, string $key, array $data): void
    {
        $this->requireOwner(true);
        if ($this->read($kind, $key) !== null) {
            throw new DomainException('Duplicate record.');
        }
        $this->records[$kind->value][$key] = json_encode(ScalarData::copy($data), JSON_THROW_ON_ERROR);
    }

    public function replace(RecordKind $kind, string $key, array $data): void
    {
        $this->requireOwner(true);
        if (in_array($kind, [RecordKind::Journal, RecordKind::Settlement, RecordKind::Unique, RecordKind::Reconciliation, RecordKind::OperationLog], true)) {
            throw new DomainException('Append-only records cannot be overwritten.');
        }
        if ($this->read($kind, $key) === null) {
            throw new DomainException('Missing record.');
        }
        $this->records[$kind->value][$key] = json_encode(ScalarData::copy($data), JSON_THROW_ON_ERROR);
    }

    public function scan(RecordKind $kind): array
    {
        $this->requireOwner();

        return array_map(static fn (string $value): array => json_decode($value, true, 64, JSON_THROW_ON_ERROR), $this->records[$kind->value] ?? []);
    }

    public function history(RecordKind $kind, PlayerId $player, HistoryQuery $query): HistoryPage
    {
        $projection = new HistoryProjection();
        $records = [];
        foreach ($this->scan($kind) as $record) {
            $row = $projection->rows($kind, $record)[$player->value] ?? null;
            if ($row !== null) {
                $records[] = $row;
            }
        }

        return (new HistoryPager())->page($records, $query, $kind);
    }

    public function hasActiveParticipation(PlayerId $player): bool
    {
        foreach ($this->scan(RecordKind::Reserve) as $row) {
            if ($row['state'] === ReservationState::Active->value && $row['request']['player_id'] === $player->value) {
                return true;
            }
        }
        foreach ($this->scan(RecordKind::Game) as $row) {
            if ($row['finish'] === null && $row['start']['player_id'] === $player->value) {
                return true;
            }
        }

        return false;
    }

    public function hasPendingTransfer(PlayerId $player): bool
    {
        foreach ($this->scan(RecordKind::Transfer) as $row) {
            if ($row['request']['player_id'] === $player->value && $row['status'] === TransferStatus::Pending->value) {
                return true;
            }
        }

        return false;
    }

    public function accountsOf(PlayerId $player): array
    {
        return array_values(array_filter($this->scan(RecordKind::Account),
            static fn (array $row): bool => $row['player_id'] === $player->value));
    }

    public function activeReserves(string $engineId, string $matchId, ?ParticipationId $participation): array
    {
        return array_values(array_filter($this->scan(RecordKind::Reserve), static fn (array $row): bool =>
            $row['state'] === ReservationState::Active->value && $row['match_id'] === $matchId && $row['request']['engine']['engine_id'] === $engineId
            && ($participation === null || $row['request']['participation_id'] === $participation->value)));
    }

    public function readyTransfers(int $now, int $limit): array
    {
        $ready = [];
        foreach ($this->scan(RecordKind::Outbox) as $work) {
            $at = max($work['due_at'], $work['lease_until']);
            if (!$work['complete'] && $at <= $now) {
                $ready[] = [$at, $work['operation_id']];
            }
        }
        usort($ready, static fn (array $a, array $b): int => ($a[0] <=> $b[0]) ?: strcmp($a[1], $b[1]));

        return array_column(array_slice($ready, 0, $limit), 1);
    }

    public function nextSequence(): int
    {
        $this->requireOwner(true);
        if ($this->sequence === PHP_INT_MAX) {
            throw new OverflowException('The history sequence is exhausted.');
        }

        return ++$this->sequence;
    }
}
