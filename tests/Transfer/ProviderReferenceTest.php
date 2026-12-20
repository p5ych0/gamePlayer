<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Transfer;

use DomainException;
use P5ych0\GamePlayer\Storage\RecordKind;
use P5ych0\GamePlayer\Tests\Support\TransferScenario;
use P5ych0\GamePlayer\Transfer\Direction;
use P5ych0\GamePlayer\Transfer\TransferResult;
use P5ych0\GamePlayer\Transfer\TransferStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProviderReferenceTest extends TestCase
{
    // Frozen examples from the original JSON encoding, including escaped Unicode and slashes.
    private const string KEY = '4d8a8c19682ee3160c6d6ad333e18979812e977950db3637eefa66fa10333f30';
    private const string CREDIT = '294e5574e7514611f145656f6f9b97c51011f8dcc1ee97874bd1ccfd98b0979b';

    public static function directions(): array
    {
        return [
            [Direction::TopUp, self::CREDIT],
            [Direction::Withdrawal, '5cb65a6ac2ae4b1d0e982d9da72b22926d01ba0642e19f6407821d4f389f7186'],
        ];
    }

    #[DataProvider('directions')]
    public function testPersistedIdentitySurvivesReplayAndOmittedReference(Direction $direction, string $fingerprint): void
    {
        $s = new TransferScenario();
        $request = $s->request('order/123', 200);
        if ($direction === Direction::Withdrawal) {
            $s->players->credit($request->player);
            $s->funds->withdraw($request, $s->provider);
        } else {
            $s->funds->topUp($request, $s->provider);
        }
        $pending = new TransferResult($request, $direction, TransferStatus::Pending, 'Код/001');
        $s->finalizer->confirm($pending);
        $s->finalizer->confirm($pending);
        $s->finalizer->confirm(new TransferResult($request, $direction, TransferStatus::Succeeded));
        $claims = $s->players->store->scan(RecordKind::Unique);
        self::assertSame([self::KEY => ['scope' => 'provider-reference', 'fingerprint' => $fingerprint]], $claims);
        self::assertSame('Код/001', $s->players->store->read(RecordKind::Transfer, 'order/123')['provider_ref']);
    }

    public function testAClaimFromAnotherScopeCannotAuthorizeAReplay(): void
    {
        $s = new TransferScenario();
        $request = $s->request('order/123', 200);
        $s->funds->topUp($request, $s->provider);
        $store = $s->players->store;
        $claim = ['scope' => 'provider-event', 'fingerprint' => self::CREDIT];
        $store->run(fn (): mixed => $store->insert(RecordKind::Unique, self::KEY, $claim));
        $this->expectException(DomainException::class);
        try {
            $s->finalizer->confirm(new TransferResult($request, Direction::TopUp, TransferStatus::Succeeded, 'Код/001'));
        } finally {
            self::assertSame([], $store->scan(RecordKind::Journal));
            self::assertSame('pending', $store->read(RecordKind::Transfer, 'order/123')['status']);
            self::assertSame($claim, $store->read(RecordKind::Unique, self::KEY));
        }
    }
}
