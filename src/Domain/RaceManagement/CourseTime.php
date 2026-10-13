<?php
declare(strict_types=1);

namespace App\Domain\RaceManagement;

use App\Domain\Exception\RaceManagementException;

/**
 * Time to sail a standard course, from the "Speed and distance charts" of World Sailing race officers
 * (D. Campbell James): windward-leeward course, or trapezoid with a reach leg two thirds of the
 * windward leg and a final reach of 0.15 nm. Tide and sea state are not taken into account.
 */
final readonly class CourseTime
{
    public const float REACH_RATIO = 0.66;
    public const float FINAL_REACH = 0.15;
    /** tolerance around the target time highlighted by the charts */
    public const float TOLERANCE = 0.05;

    private function __construct(
        public Course $course,
        public int $laps,
        public float $legLength,
        public float $upwindMinutes,
        public float $downwindMinutes,
        public float $reachMinutes,
    ) {
    }

    /**
     * @param float $legLength windward leg, in nautical miles
     */
    public static function of(BoatSpeeds $speeds, Course $course, int $laps, float $legLength): self
    {
        self::assertSailable($speeds, $course, $laps);

        return new self(
            $course,
            $laps,
            $legLength,
            $laps * $legLength * $speeds->upwind,
            $laps * $legLength * $speeds->downwind,
            Course::Trapezoid === $course ? (self::REACH_RATIO * $legLength + self::FINAL_REACH) * (float) $speeds->reach : 0.0,
        );
    }

    /**
     * Windward leg length that makes the course last the target time.
     */
    public static function forTarget(BoatSpeeds $speeds, Course $course, int $laps, float $targetMinutes): self
    {
        self::assertSailable($speeds, $course, $laps);

        $legLength = Course::Trapezoid === $course
            ? ($targetMinutes - self::FINAL_REACH * (float) $speeds->reach) / ($laps * ($speeds->upwind + $speeds->downwind) + self::REACH_RATIO * (float) $speeds->reach)
            : $targetMinutes / ($laps * ($speeds->upwind + $speeds->downwind));

        if ($legLength <= 0) {
            throw new RaceManagementException('Target time too short for this course.');
        }

        return self::of($speeds, $course, $laps, $legLength);
    }

    public function minutes(): float
    {
        return $this->upwindMinutes + $this->downwindMinutes + $this->reachMinutes;
    }

    private static function assertSailable(BoatSpeeds $speeds, Course $course, int $laps): void
    {
        if ($laps < 1) {
            throw new RaceManagementException('A course has at least one lap.');
        }
        if (Course::Trapezoid === $course && null === $speeds->reach) {
            throw new RaceManagementException(\sprintf('No reach speed for %s: trapezoid not computable.', $speeds->boatClass));
        }
    }
}
