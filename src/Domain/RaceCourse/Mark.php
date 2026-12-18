<?php
declare(strict_types=1);

namespace App\Domain\RaceCourse;

/**
 * A mark of a course, as the sailing instructions name it: "1", "1a", "2t/2b".
 */
final readonly class Mark
{
    /**
     * @param Side|null $side  side to leave it on, null for a gate (either of its marks may be rounded)
     * @param int|null  $angle interior angle of the course at this mark, in degrees, when the course states it
     */
    public function __construct(
        public string $label,
        public MarkKind $kind,
        public ?Side $side,
        public Point $at,
        public ?int $angle = null,
    ) {
    }
}
