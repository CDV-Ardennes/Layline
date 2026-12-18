<?php
declare(strict_types=1);

namespace App\Infrastructure\RaceCourse;

use App\Domain\RaceCourse\Course;
use App\Domain\RaceCourse\Line;
use App\Domain\RaceCourse\Mark;
use App\Domain\RaceCourse\MarkKind;
use App\Domain\RaceCourse\Point;
use Twig\Environment;

/**
 * Draws a course as an SVG diagram in the manner of the figures of RCV Annex S: the wind, the marks, the gates and
 * the offset marks, the start and the finish lines, the legs in rounding order and the interior angles, with French
 * labels. Not to scale. The chat shows it through CourseDiagramController, the PDF inlines it.
 */
final class CourseDiagram
{
    public const int WIDTH = 360;
    public const int HEIGHT = 420;
    /** the course area, in pixels: the wind arrow stays on its left, the legend under it */
    private const array AREA = ['left' => 60, 'top' => 40, 'width' => 270, 'height' => 320];
    private const float MARK_RADIUS = 7.0;
    /** half the distance between the two marks of a gate */
    private const float GATE = 16.0;
    private const float LINE = 30.0;
    /** legs going opposite ways between the same marks are drawn side by side */
    private const float LEG_OFFSET = 5.0;

    public function __construct(private readonly Environment $twig)
    {
    }

    public function svg(Course $course): string
    {
        return $this->twig->render('race_course/diagram.svg.twig', [
            'id' => 'parcours-'.$course->slug(),
            'title' => 'Parcours '.$course->name,
            'width' => self::WIDTH,
            'height' => self::HEIGHT,
            'legs' => $this->legs($course),
            'marks' => array_map(fn (Mark $mark): array => $this->mark($mark, self::centre($course)), $course->marks),
            'lines' => [$this->line($course->start, 'Départ'), $this->line($course->finish, 'Arrivée')],
            'angles' => $this->angles($course),
            'legend' => self::legend($course),
        ]);
    }

    /**
     * @return list<array{x1: float, y1: float, x2: float, y2: float}>
     */
    private function legs(Course $course): array
    {
        $stops = [self::px($course->start->at)];
        foreach ($course->order as $label) {
            $stops[] = self::px(self::find($course, $label)->at);
        }
        $stops[] = self::px($course->finish->at);

        $legs = [];
        for ($i = 1, $n = \count($stops); $i < $n; ++$i) {
            [$from, $to] = [$stops[$i - 1], $stops[$i]];
            $key = implode(',', [...$from, ...$to]);
            if (isset($legs[$key]) || $from === $to) {
                continue; // laps run over the same legs
            }
            [$dx, $dy] = [$to[0] - $from[0], $to[1] - $from[1]];
            $length = hypot($dx, $dy);
            [$ux, $uy] = [$dx / $length, $dy / $length];
            // on the right of the way, and clear of the marks at both ends
            [$ox, $oy] = [-$uy * self::LEG_OFFSET, $ux * self::LEG_OFFSET];
            $gap = min(self::MARK_RADIUS + 9, $length / 3);
            $legs[$key] = [
                'x1' => round($from[0] + $ox + $ux * $gap, 1),
                'y1' => round($from[1] + $oy + $uy * $gap, 1),
                'x2' => round($to[0] + $ox - $ux * $gap, 1),
                'y2' => round($to[1] + $oy - $uy * $gap, 1),
            ];
        }

        return array_values($legs);
    }

    /**
     * @param array{float, float} $centre of the course: labels go outside, angles inside
     *
     * @return array{kind: string, buoys: list<array{x: float, y: float, r: float}>, labels: list<array{x: float, y: float, text: string}>}
     */
    private function mark(Mark $mark, array $centre): array
    {
        [$x, $y] = self::px($mark->at);
        if (MarkKind::Gate === $mark->kind) {
            // seen from windward, the mark left to starboard ("2t") is on the left
            $names = explode('/', $mark->label);

            return [
                'kind' => $mark->kind->value,
                'buoys' => [['x' => $x - self::GATE, 'y' => $y, 'r' => self::MARK_RADIUS], ['x' => $x + self::GATE, 'y' => $y, 'r' => self::MARK_RADIUS]],
                'labels' => [['x' => $x - self::GATE, 'y' => $y + 22, 'text' => $names[0]], ['x' => $x + self::GATE, 'y' => $y + 22, 'text' => $names[1] ?? '']],
            ];
        }
        $radius = MarkKind::Offset === $mark->kind ? self::MARK_RADIUS - 2 : self::MARK_RADIUS;
        [$ux, $uy] = self::towards([$x, $y], $centre);

        return [
            'kind' => $mark->kind->value,
            'buoys' => [['x' => $x, 'y' => $y, 'r' => $radius]],
            'labels' => [['x' => round($x - $ux * 19, 1), 'y' => round($y - $uy * 19 + 5, 1), 'text' => $mark->label]],
        ];
    }

    /**
     * A line between a committee boat (starboard end) and a mark (port end), named under it.
     *
     * @return array{x1: float, x2: float, y: float, text: string}
     */
    private function line(Line $line, string $text): array
    {
        [$x, $y] = self::px($line->at);

        return ['x1' => $x - self::LINE, 'x2' => $x + self::LINE, 'y' => $y, 'text' => $text];
    }

    /**
     * Each interior angle, written inside the course next to its mark.
     *
     * @return list<array{x: float, y: float, text: string}>
     */
    private function angles(Course $course): array
    {
        $centre = self::centre($course);
        $angles = [];
        foreach ($course->marks as $mark) {
            if (null === $mark->angle) {
                continue;
            }
            [$x, $y] = self::px($mark->at);
            [$ux, $uy] = self::towards([$x, $y], $centre);
            $angles[] = ['x' => round($x + $ux * 28, 1), 'y' => round($y + $uy * 28 + 4, 1), 'text' => $mark->angle.'°'];
        }

        return $angles;
    }

    /**
     * @return array{float, float}
     */
    private static function centre(Course $course): array
    {
        $points = array_map(static fn (Mark $m): array => self::px($m->at), $course->marks);

        return [array_sum(array_column($points, 0)) / \count($points), array_sum(array_column($points, 1)) / \count($points)];
    }

    /**
     * The unit vector from a point to another, straight up when they are the same.
     *
     * @param array{float, float} $from
     * @param array{float, float} $to
     *
     * @return array{float, float}
     */
    private static function towards(array $from, array $to): array
    {
        $length = hypot($to[0] - $from[0], $to[1] - $from[1]);

        return $length < 1 ? [0.0, 1.0] : [($to[0] - $from[0]) / $length, ($to[1] - $from[1]) / $length];
    }

    /**
     * « Marques à laisser à bâbord », or the side of each mark when they differ.
     */
    private static function legend(Course $course): string
    {
        $sides = [];
        foreach ($course->marks as $mark) {
            if (null !== $mark->side) {
                $sides[$mark->label] = $mark->side->label();
            }
        }
        if ([] === $sides) {
            return '';
        }
        if (1 === \count(array_unique($sides))) {
            return 'Marques à laisser à '.reset($sides);
        }

        return implode(', ', array_map(static fn (string $label, string $side): string => $label.' : '.$side, array_keys($sides), $sides));
    }

    private static function find(Course $course, string $label): Mark
    {
        foreach ($course->marks as $mark) {
            if ($mark->label === $label) {
                return $mark;
            }
        }

        throw new \LogicException(\sprintf('Course "%s" has no mark "%s".', $course->name, $label));
    }

    /**
     * @return array{float, float}
     */
    private static function px(Point $point): array
    {
        return [
            round(self::AREA['left'] + $point->x / 100 * self::AREA['width'], 1),
            round(self::AREA['top'] + $point->y / 100 * self::AREA['height'], 1),
        ];
    }
}
