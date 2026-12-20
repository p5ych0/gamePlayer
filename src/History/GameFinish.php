<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\History;

use DomainException;
use InvalidArgumentException;
use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Support\ScalarData;

final readonly class GameFinish
{
    public array $scores;
    public array $ledgerEntries;

    /** @param list<GameScore> $scores @param list<string> $ledgerEntries */
    public function __construct(public int $finishedAt, public string $outcome, public GameHistoryStatus $status = GameHistoryStatus::Completed,
        public ?Amount $returned = null, array $scores = [], array $ledgerEntries = [])
    {
        new OperationId($outcome);
        if ($finishedAt < 1 || $status === GameHistoryStatus::Started || !array_is_list($scores) || !array_is_list($ledgerEntries)
            || count(array_unique($ledgerEntries)) !== count($ledgerEntries)
        ) {
            throw new InvalidArgumentException('Invalid final game-history result.');
        }
        foreach ($scores as $score) {
            if (!$score instanceof GameScore) {
                throw new InvalidArgumentException('Game-history points must have exact typed components.');
            }
        }
        foreach ($ledgerEntries as $entry) {
            new OperationId($entry);
        }
        $this->scores = array_map(static fn (GameScore $score): GameScore => $score, $scores);
        $this->ledgerEntries = ScalarData::copy($ledgerEntries);
    }

    public function toArray(): array
    {
        return ['finished_at' => $this->finishedAt, 'outcome' => $this->outcome, 'status' => $this->status->value,
            'returned' => $this->returned?->toArray(), 'scores' => array_map(static fn (GameScore $score): array => $score->toArray(), $this->scores),
            'ledger_entries' => $this->ledgerEntries];
    }

    public function requireMatches(GameStart $start): void
    {
        if ($this->finishedAt < $start->startedAt || (($start->buyIn === null) !== ($this->returned === null))
            || $start->buyIn?->asset->value !== $this->returned?->asset->value
            || ($start->buyIn === null && $this->ledgerEntries !== [])
        ) {
            throw new DomainException('Game result timeline or financial mode differs from its start.');
        }
    }
}
