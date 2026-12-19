<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Examples;

use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Funds\AssetId;
use P5ych0\GamePlayer\Funds\Assets;
use P5ych0\GamePlayer\Funds\EngineReference;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Funds\MatchSettlement;
use P5ych0\GamePlayer\Funds\Payout;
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
use P5ych0\GamePlayer\Transfer\PlayerFundsService;
use P5ych0\GamePlayer\Transfer\ProviderRegistry;
use P5ych0\GamePlayer\Transfer\TransferRequest;
use P5ych0\GamePlayer\Transfer\TransferWorker;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/LocalProvider.php';

$store = new MemoryStore();
$profiles = new ProfileRepository($store);
$provider = new LocalProvider();
$registry = new ProviderRegistry($provider);
$funds = new PlayerFundsService($store, $registry);
$worker = new TransferWorker($store, $registry);
$assets = new Assets();
$chip = new AssetId('CHIP');
$reserves = new Reservations($store);
$engine = new EngineReference('demo-engine', 'demo-instance');
// Allocate match IDs across the entire engine, even if several instances run in parallel.
$matchId = 'demo-match';
$players = [new PlayerId('123'), new PlayerId('456')];
$payouts = [];
foreach ($players as $index => $player) {
    $profiles->create(new PlayerProfile($player, 'Player ' . ($index + 1)));
    $transfer = new TransferRequest(new OperationId('top-up-' . $index), $player, $assets->whole($chip, 1500), $provider->id());
    $funds->topUp($transfer, $provider);
    $worker->dispatch($transfer->id);
    $request = new PlayRequest(new ReservationId('reserve-' . $index), $player, $engine, new ParticipationId('participation-' . $index),
        (string) ($index + 1), $assets->whole($chip, 600), time() + 600);
    $reserves->reserve($request);
    $reserves->activate($request, $matchId);
    // A real engine supplies these final balances; they are fixed example inputs here.
    $payouts[] = new Payout($request->id, $player, $request->participation, $request->amount, new Amount($chip, [1190, 1210][$index]));
}
$settlements = new Settlements($store);
$result = new MatchSettlement($engine, $matchId, 'finished', time(), $payouts);
$withdrawal = new TransferRequest(new OperationId('withdraw-100'), $players[0], $assets->whole($chip, 100), $provider->id());
$funds->withdraw($withdrawal, $provider);
$worker->dispatch($withdrawal->id);
$worker->dispatch($withdrawal->id);
// A delayed worker posts after the withdrawal. Retry the same immutable result.
$settlements->settle($result);
$settlements->settle($result);
(new LedgerAudit($store))->verify();
fwrite(STDOUT, json_encode(array_map(static fn (PlayerId $player): array => $funds->balance($player, $chip)->toArray(), $players),
    JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n");
