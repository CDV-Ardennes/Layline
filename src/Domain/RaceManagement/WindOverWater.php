<?php
declare(strict_types=1);

namespace App\Domain\RaceManagement;

use App\Domain\Exception\RaceManagementException;

/**
 * Wind felt by boats sailing in a current: the wind measured from an anchored boat (over the ground)
 * minus the velocity of the water. The course is set to this wind.
 *
 * Directions in degrees: the wind comes FROM its direction, the current flows TOWARDS its direction
 * (nautical conventions).
 */
final readonly class WindOverWater
{
    private function __construct(
        public float $direction,
        public float $speed,
        public float $shift,
        /** current flowing towards the windward side (helps upwind legs) when positive, in knots */
        public float $alongAxis,
        /** current flowing to the right of the axis seen from the leeward mark when positive, in knots */
        public float $acrossAxis,
    ) {
    }

    public static function of(float $windSpeed, float $windFrom, float $currentSpeed, float $currentTowards): self
    {
        if ($windSpeed <= 0 || $currentSpeed < 0) {
            throw new RaceManagementException('Wind speed must be positive, current speed positive or zero.');
        }

        // vectors pointing where the air / the water goes, x = east, y = north
        [$wx, $wy] = self::vector($windSpeed, $windFrom + 180);
        [$cx, $cy] = self::vector($currentSpeed, $currentTowards);
        [$x, $y] = [$wx - $cx, $wy - $cy];

        $speed = hypot($x, $y);
        if ($speed < 1e-9) {
            throw new RaceManagementException('No wind over the water: current equals wind.');
        }
        $direction = self::normalize(rad2deg(atan2($x, $y)) + 180);

        // current components in the axis of the new course
        [$ax, $ay] = self::vector(1, $direction);          // towards the windward mark
        [$rx, $ry] = self::vector(1, $direction + 90);     // to the right, facing the wind

        return new self(
            $direction,
            $speed,
            self::signed($direction - self::normalize($windFrom)),
            $cx * $ax + $cy * $ay,
            $cx * $rx + $cy * $ry,
        );
    }

    /**
     * @return array{float, float} bearings of the port and starboard ends of the start line from its middle,
     *                             perpendicular to the wind over the water (starboard end on the right facing the wind)
     */
    public function lineBearings(): array
    {
        return [self::normalize($this->direction - 90), self::normalize($this->direction + 90)];
    }

    /**
     * @return array{float, float}
     */
    private static function vector(float $length, float $bearing): array
    {
        return [$length * sin(deg2rad($bearing)), $length * cos(deg2rad($bearing))];
    }

    private static function normalize(float $degrees): float
    {
        $degrees = fmod($degrees, 360);

        return $degrees < 0 ? $degrees + 360 : $degrees;
    }

    private static function signed(float $degrees): float
    {
        $degrees = self::normalize($degrees);

        return $degrees > 180 ? $degrees - 360 : $degrees;
    }
}
