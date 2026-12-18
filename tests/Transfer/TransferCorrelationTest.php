<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Transfer;

use DomainException;
use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\ScriptedProvider;
use P5ych0\GamePlayer\Tests\Support\TransferScenario;
use P5ych0\GamePlayer\Transfer\Direction;
use P5ych0\GamePlayer\Transfer\PlayerFundsService;
use P5ych0\GamePlayer\Transfer\ProviderRegistry;
use P5ych0\GamePlayer\Transfer\TransferRequest;
use P5ych0\GamePlayer\Transfer\TransferResult;
use P5ych0\GamePlayer\Transfer\TransferStatus;
use P5ych0\GamePlayer\Transfer\VerifiedProviderEvent;
use PHPUnit\Framework\TestCase;

final class TransferCorrelationTest extends TestCase
{
    public function testSameOperationWithDifferentAmountPlayerDirectionOrProviderConflicts(): void
    {
        $scenario = new TransferScenario();
        $request = $scenario->request();
        $scenario->funds->topUp($request, $scenario->provider);
        $alternate = new ScriptedProvider($scenario->players->store, 'alternate');
        $funds = new PlayerFundsService($scenario->players->store, new ProviderRegistry($scenario->provider, $alternate), $scenario->players->clock);
        $cases = [new TransferRequest($request->id, $request->player, new Amount($request->amount->asset, 3001), 'demo'),
            new TransferRequest($request->id, $scenario->players->bob, $request->amount, 'demo'),
            new TransferRequest($request->id, $request->player, $request->amount, 'alternate')];
        foreach ($cases as $changed) {
            try {
                $funds->topUp($changed, $changed->providerId === 'demo' ? $scenario->provider : $alternate);
                self::fail('Conflicting transfer intent accepted.');
            } catch (DomainException) {
                self::assertCount(1, $scenario->players->store->scan(RecordKind::Transfer));
                self::assertSame([], $scenario->players->store->scan(RecordKind::Journal));
            }
        }
        $this->expectException(DomainException::class);
        $funds->withdraw($request, $scenario->provider);
    }

    public function testProviderReferenceAndEventIdentityAreUniqueAcrossOperations(): void
    {
        foreach (['reference', 'event'] as $collision) {
            $scenario = new TransferScenario();
            $first = $scenario->request('first');
            $second = $scenario->request('second');
            $scenario->funds->topUp($first, $scenario->provider);
            $scenario->funds->topUp($second, $scenario->provider);
            $event = VerifiedProviderEvent::authenticated('demo', 'event');
            $scenario->finalizer->confirm(new TransferResult($first, Direction::TopUp, TransferStatus::Succeeded, 'reference'), $event);
            try {
                $scenario->finalizer->confirm(new TransferResult($second, Direction::TopUp, TransferStatus::Succeeded,
                    $collision === 'reference' ? 'reference' : 'another'), $collision === 'event' ? $event : null);
                self::fail('Provider identity collision was accepted.');
            } catch (DomainException) {
                self::assertCount(1, $scenario->players->store->scan(RecordKind::Journal));
                self::assertSame(3000, $scenario->funds->balance($first->player, $first->amount->asset)->available->units);
            }
        }
    }

    public function testMismatchedConfirmationCannotAlterARecordedIntent(): void
    {
        $scenario = new TransferScenario();
        $request = $scenario->request();
        $scenario->funds->topUp($request, $scenario->provider);
        $wrong = new TransferRequest($request->id, $request->player, new Amount($request->amount->asset, 3001), 'demo');
        try {
            $scenario->finalizer->confirm(new TransferResult($wrong, Direction::TopUp, TransferStatus::Succeeded, 'provider-ref'));
            self::fail('A mismatched provider response credited funds.');
        } catch (DomainException) {
            self::assertSame([], $scenario->players->store->scan(RecordKind::Journal));
            self::assertSame([], $scenario->players->store->scan(RecordKind::Unique));
        }
    }
}
