<?php

declare(strict_types=1);

use P5ych0\GamePlayer\Funds\AssetId;
use P5ych0\GamePlayer\Funds\Bucket;
use P5ych0\GamePlayer\Funds\JournalEntry;
use P5ych0\GamePlayer\Funds\LedgerAudit;
use P5ych0\GamePlayer\Funds\LedgerLine;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Identity\PlayerId;
use P5ych0\GamePlayer\Storage\MemoryStore;
use P5ych0\GamePlayer\Storage\RecordKind;

spl_autoload_register(static function (string $class): void {
    $prefix = 'P5ych0\\GamePlayer\\';
    if (str_starts_with($class, $prefix)) {
        require dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    }
});
$size = (int) ($argv[1] ?? 1000);
$store = new MemoryStore();
$store->run(function () use ($store, $size): void {
    for ($i = 0; $i < $size; ++$i) {
        $entry = new JournalEntry(new OperationId('entry-' . $i), new AssetId('CHIP'), 'top-up', 2000000000,
            [new LedgerLine(null, Bucket::Control, -1), new LedgerLine(new PlayerId('player-' . $i), Bucket::Available, 1)]);
        $store->insert(RecordKind::Journal, $entry->id->value,
            ['sequence' => $i + 1, 'entry' => $entry->toArray(), 'fingerprint' => $entry->fingerprint(), 'changes' => []]);
    }
});
memory_reset_peak_usage();
$start = hrtime(true);
$accounts = (new LedgerAudit($store))->rebuild();
echo json_encode(['size' => $size, 'seconds' => (hrtime(true) - $start) / 1e9,
    'peak_bytes' => memory_get_peak_usage(true), 'accounts' => count($accounts),
    'hash' => hash('sha256', json_encode($accounts, JSON_THROW_ON_ERROR))], JSON_THROW_ON_ERROR) . PHP_EOL;
