<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Support;

use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Transfer\PlayerFundsService;
use P5ych0\GamePlayer\Transfer\ProviderRegistry;
use P5ych0\GamePlayer\Transfer\TransferFinalizer;
use P5ych0\GamePlayer\Transfer\TransferRequest;
use P5ych0\GamePlayer\Transfer\TransferWorker;

final readonly class TransferScenario
{
    public PlayerScenario $players;
    public ScriptedProvider $provider;
    public ProviderRegistry $registry;
    public PlayerFundsService $funds;
    public TransferWorker $worker;
    public TransferFinalizer $finalizer;

    public function __construct(bool $idempotent = true)
    {
        $this->players = new PlayerScenario();
        $this->provider = new ScriptedProvider($this->players->store, safeRetry: $idempotent);
        $this->registry = new ProviderRegistry($this->provider);
        $this->funds = new PlayerFundsService($this->players->store, $this->registry, $this->players->clock);
        $this->worker = new TransferWorker($this->players->store, $this->registry, $this->players->clock);
        $this->finalizer = new TransferFinalizer($this->players->store, $this->registry, $this->players->clock);
    }

    public function request(string $id = 'transfer-1', int $units = 3000): TransferRequest
    {
        return new TransferRequest(new OperationId($id), $this->players->alice, new Amount($this->players->chip, $units), $this->provider->id());
    }
}
