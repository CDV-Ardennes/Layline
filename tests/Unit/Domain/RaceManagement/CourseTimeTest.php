<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\RaceManagement;

use App\Domain\Exception\RaceManagementException;
use App\Domain\RaceManagement\BoatSpeeds;
use App\Domain\RaceManagement\Course;
use App\Domain\RaceManagement\CourseTime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Expected values come from the "ILCA 7" charts of the World Sailing speed and distance charts.
 */
#[CoversClass(CourseTime::class)]
final class CourseTimeTest extends TestCase
{
    private const float DELTA = 0.001;

    public function testWindwardLeewardCourse(): void
    {
        // 5-8 knots, L3, windward leg 0.5 nm: 52.5 min
        $time = CourseTime::of(new BoatSpeeds('ILCA 7', '5-8', 19, 16, 14.5), Course::WindwardLeeward, 3, 0.5);

        self::assertEqualsWithDelta(52.5, $time->minutes(), self::DELTA);
        self::assertEqualsWithDelta(28.5, $time->upwindMinutes, self::DELTA);
        self::assertEqualsWithDelta(24.0, $time->downwindMinutes, self::DELTA);
        self::assertSame(0.0, $time->reachMinutes);
    }

    public function testTrapezoidCourseAddsTheReachAndTheFinalReach(): void
    {
        // 8-12 knots, O3, windward leg 0.6 nm: 57.387 min
        $time = CourseTime::of(new BoatSpeeds('ILCA 7', '8-12', 17, 12, 9.5), Course::Trapezoid, 3, 0.6);

        self::assertEqualsWithDelta(57.387, $time->minutes(), self::DELTA);
    }

    public function testLegLengthForATargetTime(): void
    {
        $speeds = new BoatSpeeds('ILCA 7', '12-15', 16, 9, 6);

        // 12-15 knots, L2: 1 nm takes 50 min; O2: 1 nm takes 54.86 min
        self::assertEqualsWithDelta(1.0, CourseTime::forTarget($speeds, Course::WindwardLeeward, 2, 50)->legLength, self::DELTA);
        self::assertEqualsWithDelta(1.0, CourseTime::forTarget($speeds, Course::Trapezoid, 2, 54.86)->legLength, self::DELTA);
        self::assertEqualsWithDelta(54.86, CourseTime::forTarget($speeds, Course::Trapezoid, 2, 54.86)->minutes(), self::DELTA);
    }

    public function testATrapezoidNeedsAReachSpeed(): void
    {
        $this->expectException(RaceManagementException::class);

        CourseTime::of(new BoatSpeeds('Nacra 17', '5-8', 12, 6, null), Course::Trapezoid, 2, 0.5);
    }

    public function testACourseHasAtLeastOneLap(): void
    {
        $this->expectException(RaceManagementException::class);

        CourseTime::of(new BoatSpeeds('ILCA 7', '5-8', 19, 16, 14.5), Course::WindwardLeeward, 0, 0.5);
    }
}
