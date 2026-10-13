<?php
declare(strict_types=1);

namespace App\Domain\RaceManagement;

/**
 * Speeds of a class in one wind range, in minutes per nautical mile (the unit of race officers' charts).
 */
final readonly class BoatSpeeds
{
    public function __construct(
        public string $boatClass,
        public string $windRange,
        public float $upwind,
        public float $downwind,
        public ?float $reach,
    ) {
    }
}
