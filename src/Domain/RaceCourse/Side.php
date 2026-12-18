<?php
declare(strict_types=1);

namespace App\Domain\RaceCourse;

/**
 * The side a mark is left on when rounding or passing it.
 */
enum Side: string
{
    case Port = 'babord';
    case Starboard = 'tribord';

    public function label(): string
    {
        return match ($this) {
            self::Port => 'bâbord',
            self::Starboard => 'tribord',
        };
    }
}
