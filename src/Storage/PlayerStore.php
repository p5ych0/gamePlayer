<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Storage;

/** Data-only persistence SPI. Domain repositories own decoding and business validation. */
interface PlayerStore
{
    public function transaction(): Transaction;

    /** Locks include absent keys and last until the outer transaction ends. */
    public function lock(RecordKind $kind, array $keys): void;

    public function read(RecordKind $kind, string $key): ?array;

    public function insert(RecordKind $kind, string $key, array $data): void;

    public function replace(RecordKind $kind, string $key, array $data): void;

    /** @return array<string, array> */
    public function scan(RecordKind $kind): array;

    public function nextSequence(): int;
}
