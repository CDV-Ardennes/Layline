<?php
declare(strict_types=1);

namespace App\Domain\RaceCourse;

use App\Domain\Exception\CourseException;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * A course of the sailing instructions: its marks, the order in which they are rounded or passed and the side each
 * is left on, the start and the finish. The diagram and the rounding order are both made from it, so they can't
 * disagree.
 *
 * @phpstan-type PointData array{x: float, y: float}
 * @phpstan-type CourseData array{
 *     name: string,
 *     shape: string,
 *     laps: int,
 *     order: list<string>,
 *     marks: list<array{label: string, kind: string, side: string|null, x: float, y: float, angle: int|null}>,
 *     start: array{position: string, x: float, y: float},
 *     finish: array{position: string, x: float, y: float},
 * }
 */
final readonly class Course
{
    private const string SEPARATOR = ' – ';

    /**
     * @param list<Mark>   $marks each mark of the order, once
     * @param list<string> $order labels of the marks, in rounding order, between the start and the finish
     */
    public function __construct(
        public string $name,
        public Shape $shape,
        public int $laps,
        public array $marks,
        public array $order,
        public Line $start,
        public Line $finish,
    ) {
        if ('' === trim($name)) {
            throw CourseException::emptyName();
        }
        if ([] === $order) {
            throw CourseException::emptyOrder();
        }
        $labels = array_map(static fn (Mark $m): string => $m->label, $marks);
        foreach ($order as $label) {
            if (!\in_array($label, $labels, true)) {
                throw CourseException::unknownMark($label, $shape->label(), $labels);
            }
        }
    }

    /**
     * The key of the course in its conversation, and the name of its diagram: "L2" → "l2", "Trapèze intérieur" →
     * "trapeze-interieur".
     */
    public function slug(): string
    {
        return self::slugOf($this->name);
    }

    public static function slugOf(string $name): string
    {
        return (new AsciiSlugger('fr'))->slug(trim($name))->lower()->toString();
    }

    /**
     * "Départ – 1 – 2t/2b – 1 – Arrivée", as in the tables of RCV Annex S.
     */
    public function roundingOrder(): string
    {
        return implode(self::SEPARATOR, ['Départ', ...$this->order, 'Arrivée']);
    }

    /**
     * "Marques à laisser à bâbord", or the side of each mark when they differ, and the gates.
     */
    public function sides(): string
    {
        $bySide = [];
        $gates = [];
        foreach ($this->marks as $mark) {
            if (null === $mark->side) {
                $gates[] = $mark->label;
            } else {
                $bySide[$mark->side->label()][] = $mark->label;
            }
        }
        $parts = [];
        if (1 === \count($bySide)) {
            $parts[] = 'Marques à laisser à '.array_key_first($bySide);
        } else {
            foreach ($bySide as $side => $labels) {
                $parts[] = \sprintf('%s %s à laisser à %s', 1 === \count($labels) ? 'Marque' : 'Marques', implode(', ', $labels), $side);
            }
        }
        foreach ($gates as $gate) {
            $parts[] = \sprintf('porte %s : passer entre les marques et contourner l’une ou l’autre', $gate);
        }

        return implode(' ; ', $parts).'.';
    }

    /**
     * "Angles intérieurs : 1 : 45°, 2 : 90°, 3 : 45°.", empty when the course states none.
     */
    public function angles(): string
    {
        $angles = [];
        foreach ($this->marks as $mark) {
            if (null !== $mark->angle) {
                $angles[] = \sprintf('%s : %d°', $mark->label, $mark->angle);
            }
        }

        return [] === $angles ? '' : 'Angles intérieurs : '.implode(', ', $angles).'.';
    }

    /**
     * @return CourseData
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'shape' => $this->shape->value,
            'laps' => $this->laps,
            'order' => $this->order,
            'marks' => array_map(static fn (Mark $m): array => [
                'label' => $m->label,
                'kind' => $m->kind->value,
                'side' => $m->side?->value,
                'x' => $m->at->x,
                'y' => $m->at->y,
                'angle' => $m->angle,
            ], $this->marks),
            'start' => ['position' => $this->start->position->value, 'x' => $this->start->at->x, 'y' => $this->start->at->y],
            'finish' => ['position' => $this->finish->position->value, 'x' => $this->finish->at->x, 'y' => $this->finish->at->y],
        ];
    }

    /**
     * @param CourseData $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['name'],
            Shape::from($data['shape']),
            $data['laps'],
            array_map(static fn (array $m): Mark => new Mark(
                $m['label'],
                MarkKind::from($m['kind']),
                null === $m['side'] ? null : Side::from($m['side']),
                new Point($m['x'], $m['y']),
                $m['angle'],
            ), $data['marks']),
            $data['order'],
            new Line(LinePosition::from($data['start']['position']), new Point($data['start']['x'], $data['start']['y'])),
            new Line(LinePosition::from($data['finish']['position']), new Point($data['finish']['x'], $data['finish']['y'])),
        );
    }
}
