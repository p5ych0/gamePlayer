<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Tests\Funds;

use InvalidArgumentException;
use OverflowException;
use P5ych0\GamePlayer\Funds\Amount;
use P5ych0\GamePlayer\Funds\AssetDefinition;
use P5ych0\GamePlayer\Funds\AssetId;
use P5ych0\GamePlayer\Funds\Assets;
use P5ych0\GamePlayer\Funds\IntegerMath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExactAmountTest extends TestCase
{
    public function testAssetsHaveExplicitPrecisionWithoutImplicitConversion(): void
    {
        $chip = new AssetId('CHIP');
        $token = new AssetId('TOKEN');
        $assets = new Assets([new AssetDefinition($chip, 2), new AssetDefinition($token, 1000)]);
        self::assertSame(1200, $assets->whole($chip, 600)->units);
        self::assertSame(3000, $assets->whole($token, 3)->units);
        self::assertSame(1, Amount::fromArray(['asset_id' => 'CHIP', 'units' => 1])->units);
        $this->expectException(InvalidArgumentException::class);
        $assets->whole($chip, 1)->plus($assets->whole($token, 1));
    }

    public static function invalidAmounts(): array
    {
        return [[['asset_id' => 'CHIP', 'units' => 1.5]], [['asset_id' => 'CHIP', 'units' => '2']],
            [['asset_id' => 'CHIP', 'units' => -1]], [['asset_id' => 'CHIP']], [['asset_id' => 'CHIP', 'units' => 1, 'round' => true]]];
    }

    #[DataProvider('invalidAmounts')]
    public function testNonExactOrMalformedAmountsAreRejected(array $data): void
    {
        $this->expectException(InvalidArgumentException::class);
        Amount::fromArray($data);
    }

    public static function overflows(): array
    {
        return [[PHP_INT_MAX, 1], [PHP_INT_MIN, -1]];
    }

    #[DataProvider('overflows')]
    public function testSignedOverflowNeverBecomesAFloat(int $left, int $right): void
    {
        $this->expectException(OverflowException::class);
        IntegerMath::add($left, $right);
    }

    public function testUnsupportedAssetsAndZeroContributionsAreRejected(): void
    {
        try {
            (new Assets())->whole(new AssetId('UNKNOWN'), 1);
            self::fail('An unsupported asset was converted.');
        } catch (InvalidArgumentException) {
            self::assertSame(2, (new Assets())->require(new AssetId('CHIP'))->unitsPerWhole);
        }
        $this->expectException(InvalidArgumentException::class);
        (new Amount(new AssetId('CHIP'), 0))->positive();
    }
}
