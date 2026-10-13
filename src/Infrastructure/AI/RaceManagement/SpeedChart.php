<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\RaceManagement;

use App\Domain\RaceManagement\BoatSpeeds;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function Symfony\Component\String\u;

/**
 * Speeds per class and wind range (minutes per mile), from the World Sailing "Speed and distance
 * charts" (D. Campbell James: Olympic classes v11 December 2021, youth classes), exported to
 * data/divers/temps-cible.csv.
 */
final class SpeedChart
{
    /** wind ranges of the charts, lower bound in knots => name */
    private const array RANGES = [15 => '15+', 12 => '12-15', 8 => '8-12', 5 => '5-8'];

    /** other names of the classes */
    private const array ALIASES = [
        'laser' => 'ILCA 7',
        'laser standard' => 'ILCA 7',
        'laser radial' => 'ILCA 6',
        'radial' => 'ILCA 6',
        '470' => '470 Mixte',
        'nacra' => 'Nacra 17',
        '49er fx' => '49erFX',
        'fx' => '49erFX',
    ];

    /** @var array<string, array<string, BoatSpeeds>>|null class => wind range => speeds */
    private ?array $speeds = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/data/divers/temps-cible.csv')]
        private readonly string $file,
    ) {
    }

    /**
     * @return list<string>
     */
    public function classes(): array
    {
        return array_map(strval(...), array_keys($this->chart())); // "420" is an integer key
    }

    /**
     * Name of the class as in the charts, from a loosely written one ("ilca7", "Laser Radial"), or null.
     */
    public function boatClass(string $name): ?string
    {
        $wanted = self::normalize($name);
        foreach ($this->classes() as $class) {
            if (self::normalize($class) === $wanted) {
                return $class;
            }
        }
        foreach (self::ALIASES as $alias => $class) {
            if (self::normalize((string) $alias) === $wanted) { // "470" is an integer key
                return $class;
            }
        }

        return null;
    }

    /**
     * Wind range of the charts for a wind speed, or null under 5 knots.
     */
    public static function windRange(float $knots): ?string
    {
        foreach (self::RANGES as $lower => $range) {
            if ($knots >= $lower) {
                return $range;
            }
        }

        return null;
    }

    public function speeds(string $class, string $windRange): ?BoatSpeeds
    {
        return $this->chart()[$class][$windRange] ?? null;
    }

    /**
     * @return array<string, array<string, BoatSpeeds>>
     */
    private function chart(): array
    {
        if (null !== $this->speeds) {
            return $this->speeds;
        }

        $this->speeds = [];
        $lines = file($this->file, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) ?: [];
        foreach (\array_slice($lines, 1) as $line) {
            [$class, , $range, $upwind, $downwind, $reach] = str_getcsv($line, ';', escape: '');
            $this->speeds[(string) $class][(string) $range] = new BoatSpeeds((string) $class, (string) $range, (float) $upwind, (float) $downwind, '' === $reach ? null : (float) $reach);
        }

        return $this->speeds;
    }

    private static function normalize(string $name): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', u($name)->ascii()->lower()->toString());
    }
}
