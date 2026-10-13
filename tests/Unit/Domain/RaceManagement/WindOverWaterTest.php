<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\RaceManagement;

use App\Domain\Exception\RaceManagementException;
use App\Domain\RaceManagement\WindOverWater;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(WindOverWater::class)]
final class WindOverWaterTest extends TestCase
{
    private const float DELTA = 0.01;

    public function testACrossCurrentTurnsTheWind(): void
    {
        // CCA race committee seminar: 12 knots from 000°, current 2 knots setting 270° -> about 350°
        $wind = WindOverWater::of(12, 0, 2, 270);

        self::assertEqualsWithDelta(350.54, $wind->direction, self::DELTA);
        self::assertEqualsWithDelta(-9.46, $wind->shift, self::DELTA);
        self::assertEqualsWithDelta(sqrt(148), $wind->speed, self::DELTA);
        self::assertEqualsWithDelta([260.54, 80.54], $wind->lineBearings(), self::DELTA);
    }

    public function testACurrentAlongTheWindChangesOnlyItsSpeed(): void
    {
        // current setting towards the wind (000°): stronger wind over the water, helps upwind
        $wind = WindOverWater::of(10, 0, 2, 0);

        self::assertEqualsWithDelta(0.0, $wind->direction, self::DELTA);
        self::assertEqualsWithDelta(0.0, $wind->shift, self::DELTA);
        self::assertEqualsWithDelta(12.0, $wind->speed, self::DELTA);
        self::assertEqualsWithDelta(2.0, $wind->alongAxis, self::DELTA);
        self::assertEqualsWithDelta(0.0, $wind->acrossAxis, self::DELTA);
    }

    /**
     * Values of the CCA table "angles b de ligne de départ" (wind / current ratio, angle a).
     *
     * @return iterable<string, array{float, float, float}>
     */
    public static function lineAngles(): iterable
    {
        yield 'V/C 1, 90°' => [1, 90, 45.0];
        yield 'V/C 1, 15°' => [1, 15, 82.5];
        yield 'V/C 2, 45°' => [2, 45, 28.675];
        yield 'V/C 5, 30°' => [5, 30, 6.896];
    }

    #[DataProvider('lineAngles')]
    public function testShiftMatchesTheCcaTable(float $ratio, float $angle, float $shift): void
    {
        // wind blowing towards 000° (from 180°), current setting at the angle a from it
        $wind = WindOverWater::of($ratio, 180, 1, $angle);

        self::assertEqualsWithDelta($shift, abs($wind->shift), self::DELTA);
    }

    public function testACurrentAsStrongAsTheWindLeavesNoWind(): void
    {
        $this->expectException(RaceManagementException::class);

        WindOverWater::of(2, 0, 2, 180);
    }
}
