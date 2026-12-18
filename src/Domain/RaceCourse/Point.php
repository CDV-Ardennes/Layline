<?php
declare(strict_types=1);

namespace App\Domain\RaceCourse;

/**
 * A place on the course diagram, not to scale: x from 0 (left) to 100 (right), y from 0 (windward, top) to 100
 * (leeward, bottom).
 */
final readonly class Point
{
    public function __construct(
        public float $x,
        public float $y,
    ) {
    }
}
