<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Action;

use DomainException;
use P5ych0\GamePlayer\Action\ActionContext;
use P5ych0\GamePlayer\Action\ActionService;
use P5ych0\GamePlayer\Action\PlayerAction;
use P5ych0\GamePlayer\Action\PlayerCommand;
use P5ych0\GamePlayer\Action\TargetActionHandler;
use P5ych0\GamePlayer\Funds\EngineReference;
use P5ych0\GamePlayer\Identity\OperationId;
use P5ych0\GamePlayer\Profile\PlayerContext;
use P5ych0\GamePlayer\Profile\ProfileStatus;
use P5ych0\GamePlayer\Tests\Support\ActionTargetStub;
use P5ych0\GamePlayer\Tests\Support\PlayerScenario;
use PHPUnit\Framework\TestCase;

final class ActionServiceTest extends TestCase
{
    private function service(PlayerScenario $scenario): ActionService
    {
        return new ActionService($scenario->profiles, array_map(static fn (string $id): TargetActionHandler =>
            new TargetActionHandler(new PlayerAction($id, ucfirst($id), $id !== 'leave')), ['join', 'leave', 'ready', 'act', 'spin']));
    }

    public function testGenericHandlersSupportCardsAndNonCardActionsWithoutProfileChanges(): void
    {
        $scenario = new PlayerScenario();
        $service = $this->service($scenario);
        $card = new ActionTargetStub(new EngineReference('cards', 'table-1'));
        $slot = new ActionTargetStub(new EngineReference('slot', 'slot-1'));
        $slot->permitted = ['spin'];
        $actor = new PlayerContext($scenario->alice, 'current');
        $context = new ActionContext($actor, $slot);
        self::assertSame(['spin'], array_column($service->available($context), 'id'));
        $result = $service->execute(new PlayerCommand(new OperationId('command'), $slot->reference(), 'spin', 0), $context);
        self::assertSame(1, $result->revision);
        self::assertSame(0, $card->revision);
        self::assertSame(['id', 'display_name', 'status'], array_keys($scenario->profiles->get($scenario->alice)->toArray()));
    }

    public function testBlockingAfterDiscoveryRechecksTheProfileAndStillAllowsLeaving(): void
    {
        $scenario = new PlayerScenario();
        $service = $this->service($scenario);
        $target = new ActionTargetStub(new EngineReference('custom', 'instance'));
        $context = new ActionContext(new PlayerContext($scenario->alice, 'current'), $target);
        self::assertCount(5, $service->available($context));
        $scenario->profiles->changeStatus($scenario->alice, ProfileStatus::Blocked);
        self::assertSame(['leave'], array_column($service->available($context), 'id'));
        try {
            $service->execute(new PlayerCommand(new OperationId('join-command'), $target->reference(), 'join', 0), $context);
            self::fail('Stale discovered permission bypassed profile blocking.');
        } catch (DomainException) {
            self::assertSame(0, $target->revision);
        }
        self::assertSame(1, $service->execute(new PlayerCommand(new OperationId('leave-command'), $target->reference(), 'leave', 0), $context)->revision);
    }

    public function testReplacedControllersAndForgedTargetsCannotExecuteCommands(): void
    {
        $scenario = new PlayerScenario();
        $service = $this->service($scenario);
        $target = new ActionTargetStub(new EngineReference('cards', 'table-1'));
        $context = new ActionContext(new PlayerContext($scenario->alice, 'current'), $target);
        try {
            $service->execute(new PlayerCommand(new OperationId('command'), new EngineReference('cards', 'table-2'), 'act', 0), $context);
            self::fail('A command escaped its verified target.');
        } catch (DomainException) {
            self::assertSame(0, $target->revision);
        }
        $target->controller = 'replacement';
        self::assertSame([], $service->available($context));
        $this->expectException(DomainException::class);
        $service->execute(new PlayerCommand(new OperationId('command'), $target->reference(), 'act', 0), $context);
    }
}
