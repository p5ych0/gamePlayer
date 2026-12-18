<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Storage;

use Closure;
use DomainException;
use OverflowException;
use P5ych0\GamePlayer\Support\ScalarData;
use Throwable;

/** Per-application in-memory adapter; no globals and no distributed locking claim. */
final class MemoryStore implements PlayerStore, Transaction
{
    private array $records = [];
    private int $sequence = 0;
    private int $depth = 0;
    private ?string $owner = null;

    public function transaction(): self
    {
        return $this;
    }

    public function active(): bool
    {
        return $this->depth > 0;
    }

    private function requireOwner(bool $write = false): void
    {
        if (($this->active() && (new ExecutionOwner())->current() !== $this->owner) || ($write && !$this->active())) {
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

    public function nextSequence(): int
    {
        $this->requireOwner(true);
        if ($this->sequence === PHP_INT_MAX) {
            throw new OverflowException('The history sequence is exhausted.');
        }

        return ++$this->sequence;
    }
}
