<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Transfer;

use InvalidArgumentException;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\TransferScenario;
use P5ych0\GamePlayer\Transfer\TransferOutbox;
use PHPUnit\Framework\TestCase;

final class OutboxLeaseTest extends TestCase
{
    public function testPollBatchesUseReadyTimeThenBytewiseIdentityAndExcludeClaimedWork(): void
    {
        $scenario = new TransferScenario();
        $clock = $scenario->players->clock;
        $queue = new TransferOutbox($scenario->players->store, $clock);
        $oldest = $scenario->request('oldest');
        $scenario->funds->topUp($oldest, $scenario->provider);
        ++$clock->timestamp;
        foreach (['2', '10'] as $id) {
            $scenario->funds->topUp($scenario->request($id), $scenario->provider);
        }
        self::assertSame(['oldest', '10'], array_column($queue->due(2), 'value'));
        self::assertNotNull($queue->claim($oldest->id));
        self::assertSame(['10', '2'], array_column($queue->due(2), 'value'));
        $clock->timestamp += 120;
        self::assertSame(['10', '2', 'oldest'], array_column($queue->due(3), 'value'));
        $this->expectException(InvalidArgumentException::class);
        $queue->due(0);
    }

    public function testWorkerRestartReconcilesAnExpiredLeaseAndAnOldLeaseCannotReleaseTheNewOne(): void
    {
        $scenario = new TransferScenario();
        $request = $scenario->request();
        $scenario->funds->topUp($request, $scenario->provider);
        $queue = new TransferOutbox($scenario->players->store, $scenario->players->clock);
        self::assertSame([$request->id->value], array_column($queue->due(), 'value'));
        $first = $queue->claim($request->id);
        self::assertNotNull($first);
        self::assertNull($queue->claim($request->id));
        self::assertSame([], $queue->due());
        $scenario->players->clock->timestamp += 120;
        $second = $queue->claim($request->id);
        self::assertSame(2, $second->attempt);
        $queue->release($first);
        self::assertSame($second->token, $scenario->players->store->read(RecordKind::Outbox, $request->id->value)['lease_token']);
        $queue->release($second);
        self::assertSame([], $queue->due());
        $scenario->players->clock->timestamp += 30;
        self::assertCount(1, $queue->due());
    }
}
