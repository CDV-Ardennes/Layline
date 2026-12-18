<?php
declare(strict_types=1);

namespace App\Domain\RaceCourse;

/**
 * The start or the finish line: where it lies on the course, and its middle on the diagram.
 */
final readonly class Line
{
    public function __construct(
        public LinePosition $position,
        public Point $at,
    ) {
    }
}
