<?php
declare(strict_types=1);

namespace App\Domain\RaceCourse;

use App\Domain\Exception\CourseException;

/**
 * Builds a course from its shape: the Annex S courses as their tables give them, the shapes of
 * schemas-de-parcours.pdf with their usual order, or any order of their marks, gates and offset marks.
 */
final class CoursePresets
{
    /** "1", "1a" (offset mark of 1), "2t/2b" (gate at 2), as the sailing instructions write them */
    private const string LABEL = '#^(\d+)(?:(a)|([tb])/(\d+)([tb]))?$#';
    /** distance between a mark and its offset mark, and between the two marks of a gate, on the diagram */
    private const float OFFSET = 12.0;

    /**
     * @param string|null       $name  defaults to the Annex S signal ("L3"), or to the shape
     * @param int               $laps  number of the Annex S signal ("L3": 3), or number of laps
     * @param list<string>|null $order labels between the start and the finish ("1", "4", "1", "2", "3"), instead of the shape's order
     * @param Side              $side  side to leave the marks on, gates excepted
     */
    public static function build(
        Shape $shape,
        int $laps,
        ?string $name = null,
        ?array $order = null,
        Side $side = Side::Port,
        LinePosition $start = LinePosition::Leeward,
        ?LinePosition $finish = null,
    ): Course {
        if ($laps < $shape->minLaps() || $laps > $shape->maxLaps()) {
            throw CourseException::laps($laps, $shape->minLaps(), $shape->maxLaps());
        }
        $positions = $shape->positions();
        $order = null === $order ? $shape->order($laps) : array_values(array_filter(array_map(self::normalize(...), $order), static fn (string $l): bool => '' !== $l));

        $marks = [];
        foreach ($order as $label) {
            $marks[$label] ??= self::mark($label, $shape, $positions, $side);
        }

        return new Course(
            $name ?? ($shape->isAnnexS() ? $shape->value.$laps : ucfirst($shape->label())),
            $shape,
            $laps,
            array_values($marks),
            $order,
            new Line($start, self::line($start, $positions, false)),
            new Line($finish ??= $shape->finish(), self::line($finish, $positions, true)),
        );
    }

    /**
     * " 2B / 2T " → "2t/2b": the starboard mark of a gate comes first, as in Annex S. "Départ" and "Arrivée" are dropped.
     */
    private static function normalize(string $label): string
    {
        $label = (string) preg_replace('/\s+/', '', mb_strtolower(trim($label)));
        if (preg_match('/^(?:d[ée]part|arriv[ée]e)$/u', $label)) {
            return ''; // the start and the finish frame the order, they are not marks
        }
        if (preg_match('#^(\d+)b/(\d+)t$#', $label, $m)) {
            return \sprintf('%st/%sb', $m[2], $m[1]);
        }

        return $label;
    }

    /**
     * @param non-empty-array<int, array{Point, int|null}> $positions
     */
    private static function mark(string $label, Shape $shape, array $positions, Side $side): Mark
    {
        if (!preg_match(self::LABEL, $label, $m, \PREG_UNMATCHED_AS_NULL) || !isset($positions[(int) $m[1]])) {
            throw CourseException::unknownMark($label, $shape->label(), self::labels($positions));
        }
        [$at, $angle] = $positions[(int) $m[1]];
        if ('a' === $m[2]) {
            // the offset mark lies on the side the boats turn to after rounding the mark
            $dx = Side::Port === $side ? -self::OFFSET : self::OFFSET;

            return new Mark($label, MarkKind::Offset, $side, new Point($at->x + $dx, $at->y + 3));
        }
        if (null !== $m[3]) {
            if ($m[1] !== $m[4] || $m[3] === $m[5]) {
                throw CourseException::unknownMark($label, $shape->label(), self::labels($positions));
            }

            return new Mark($label, MarkKind::Gate, null, $at);
        }

        return new Mark($label, MarkKind::Mark, $side, $at, $angle);
    }

    /**
     * The start or the finish line, by where it lies: to leeward of the course, beside the windward mark, or on a reach
     * from the leeward mark of the left side.
     *
     * @param non-empty-array<int, array{Point, int|null}> $positions
     */
    private static function line(LinePosition $position, array $positions, bool $finish): Point
    {
        $points = array_map(static fn (array $p): Point => $p[0], array_values($positions));
        usort($points, static fn (Point $a, Point $b): int => $a->y <=> $b->y);
        $windward = $points[0];
        $leeward = $points[\count($points) - 1];

        return match ($position) {
            // the start line lies square to the wind, to leeward of the windward mark
            LinePosition::Leeward => $finish ? new Point(min(90, $leeward->x + 28), $leeward->y + 6) : new Point($windward->x, min(94, $leeward->y + 16)),
            LinePosition::Windward => $finish ? new Point(min(90, $windward->x + 20), $windward->y + 9) : new Point($windward->x, max(2, $windward->y - 8)),
            LinePosition::Reach => self::reach($points),
        };
    }

    /**
     * @param non-empty-list<Point> $points sorted from windward to leeward
     */
    private static function reach(array $points): Point
    {
        $left = $points;
        usort($left, static fn (Point $a, Point $b): int => [$a->x, -$a->y] <=> [$b->x, -$b->y]);

        return new Point($left[0]->x, min(94, $left[0]->y + 20));
    }

    /**
     * @param non-empty-array<int, array{Point, int|null}> $positions
     *
     * @return list<string>
     */
    private static function labels(array $positions): array
    {
        return array_map(strval(...), array_keys($positions));
    }
}
