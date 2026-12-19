<?php

declare(strict_types=1);

use P5ych0\GamePlayer\Funds\AssetId;
use P5ych0\GamePlayer\Funds\Bucket;
use P5ych0\GamePlayer\Funds\JournalEntry;
use P5ych0\GamePlayer\Funds\LedgerLine;
use P5ych0\GamePlayer\Funds\LedgerProjection;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Identity\PlayerId;

spl_autoload_register(static function (string $class): void {
    $prefix = 'P5ych0\\GamePlayer\\';
    if (str_starts_with($class, $prefix)) {
        require dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    }
});
$size = (int) ($argv[1] ?? 1000);
$repeat = ($argv[2] ?? '') === 'repeat';
$accounts = [];
$projection = new LedgerProjection();
$checks = 0;
$start = hrtime(true);
for ($i = 0; $i < $size; ++$i) {
    $asset = new AssetId($repeat && $i % 2 === 0 ? 'SECOND' : 'CHIP');
    $player = new PlayerId('player-' . ($repeat ? $i % 100 : $i));
    $entry = new JournalEntry(new OperationId('entry-' . $i), $asset, 'top-up', 2000000000,
        [new LedgerLine(null, Bucket::Control, -1), new LedgerLine($player, Bucket::Available, 1)]);
    if (method_exists($projection, 'applyInPlace')) {
        $projection->applyInPlace($accounts, $entry);
        $checks += 2;
    } else {
        $accounts = $projection->apply($accounts, $entry);
        $checks += count($accounts);
    }
    if (($i + 1) % 100 === 0 && hrtime(true) - $start > 15000000000) {
        ++$i;
        break;
    }
}
ksort($accounts);
echo json_encode(['requested' => $size, 'completed' => $i, 'repeat' => $repeat,
    'seconds' => (hrtime(true) - $start) / 1e9, 'peak_bytes' => memory_get_peak_usage(true),
    'account_validations_from_executed_entries' => $checks,
    'result_hash' => hash('sha256', json_encode($accounts, JSON_THROW_ON_ERROR))], JSON_THROW_ON_ERROR) . PHP_EOL;
