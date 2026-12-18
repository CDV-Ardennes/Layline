<?php
declare(strict_types=1);

namespace App\Domain\RaceCourse;

/**
 * Where the start or the finish line lies on the course.
 */
enum LinePosition: string
{
    case Leeward = 'sous-le-vent';
    case Windward = 'au-vent';
    case Reach = 'largue';

    public function label(): string
    {
        return match ($this) {
            self::Leeward => 'sous le vent',
            self::Windward => 'au vent',
            self::Reach => 'sur un largue',
        };
    }
}
