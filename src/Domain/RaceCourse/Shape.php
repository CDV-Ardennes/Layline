<?php
declare(strict_types=1);

namespace App\Domain\RaceCourse;

/**
 * Course shapes: the courses of RCV Annex S (signals L, LA, W, WA, TL, TW followed by a number) and the shapes of
 * data/divers/schemas-de-parcours.pdf (windward–leeward, triangle, trapezoid).
 */
enum Shape: string
{
    case L = 'L';
    case LA = 'LA';
    case W = 'W';
    case WA = 'WA';
    case TL = 'TL';
    case TW = 'TW';
    case WindwardLeeward = 'banane';
    case Triangle4590 = 'triangle-45-90-45';
    case Triangle60 = 'triangle-60-60-60';
    case Trapezoid = 'trapeze';

    public function label(): string
    {
        return match ($this) {
            self::L => 'au vent / sous le vent, arrivée sous le vent',
            self::LA => 'au vent / sous le vent avec marque de dégagement, arrivée sous le vent',
            self::W => 'au vent / sous le vent, arrivée au vent',
            self::WA => 'au vent / sous le vent avec marque de dégagement, arrivée au vent',
            self::TL => 'triangle, arrivée sous le vent',
            self::TW => 'triangle, arrivée au vent',
            self::WindwardLeeward => 'au vent / sous le vent',
            self::Triangle4590 => 'triangle 45°-90°-45°',
            self::Triangle60 => 'triangle 60°-60°-60°',
            self::Trapezoid => 'trapèze',
        };
    }

    /**
     * Annex S courses are named after their signal and their number of laps: "L2", "TW3".
     */
    public function isAnnexS(): bool
    {
        return \in_array($this, [self::L, self::LA, self::W, self::WA, self::TL, self::TW], true);
    }

    public function minLaps(): int
    {
        return $this->isAnnexS() ? 2 : 1;
    }

    public function maxLaps(): int
    {
        return 6;
    }

    /**
     * The numbered marks of the shape on the diagram, with the interior angle of the course when the shape states it.
     * An offset mark ("1a") or a gate ("2t/2b") stands at one of them.
     *
     * @return non-empty-array<int, array{Point, int|null}> by number of mark
     */
    public function positions(): array
    {
        return match ($this) {
            self::L, self::LA, self::W, self::WA, self::WindwardLeeward => [
                1 => [new Point(50, 12), null],
                2 => [new Point(50, 76), null],
            ],
            self::TL, self::TW => [
                1 => [new Point(60, 12), null],
                2 => [new Point(27, 45), null],
                3 => [new Point(60, 78), null],
            ],
            self::Triangle4590 => [
                1 => [new Point(60, 12), 45],
                2 => [new Point(27, 45), 90],
                3 => [new Point(60, 78), 45],
            ],
            self::Triangle60 => [
                1 => [new Point(64, 15), 60],
                2 => [new Point(12, 45), 60],
                3 => [new Point(64, 75), 60],
            ],
            self::Trapezoid => [
                1 => [new Point(68, 10), 60],
                2 => [new Point(22, 32), 120],
                3 => [new Point(22, 68), 120],
                4 => [new Point(68, 60), null],
            ],
        };
    }

    /**
     * The rounding order of the shape: Annex S tables, and the examples of schemas-de-parcours.pdf.
     *
     * @param int $laps the number of the Annex S signal ("L3": 3), or the number of laps of the other shapes
     *
     * @return list<string>
     */
    public function order(int $laps): array
    {
        return match ($this) {
            self::L => ['1', ...self::repeat(['2t/2b', '1'], $laps - 1)],
            self::LA => ['1', '1a', ...self::repeat(['2t/2b', '1', '1a'], $laps - 1)],
            self::W => self::repeat(['1', '2t/2b'], $laps - 1),
            self::WA => self::repeat(['1', '1a', '2t/2b'], $laps - 1),
            self::TL => ['1', '2', '3', '1', ...self::repeat(['3', '1'], $laps - 2)],
            self::TW => ['1', '2', '3', ...self::repeat(['1', '3'], $laps - 2)],
            self::WindwardLeeward => self::repeat(['1', '2'], $laps),
            self::Triangle4590, self::Triangle60 => ['1', '2', '3', ...self::repeat(['1', '3'], $laps - 1)],
            self::Trapezoid => ['1', '2', '3', ...self::repeat(['2', '3'], $laps - 1)],
        };
    }

    public function finish(): LinePosition
    {
        return match ($this) {
            self::L, self::LA, self::TL => LinePosition::Leeward,
            self::Trapezoid => LinePosition::Reach,
            default => LinePosition::Windward,
        };
    }

    /**
     * @param list<string> $labels
     *
     * @return list<string>
     */
    private static function repeat(array $labels, int $times): array
    {
        return array_merge(...array_fill(0, max(0, $times), $labels));
    }
}
