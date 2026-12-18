<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\RaceCourse;

use App\Domain\Exception\CourseException;
use App\Domain\RaceCourse\Course;
use App\Domain\RaceCourse\CoursePresets;
use App\Domain\RaceCourse\LinePosition;
use App\Domain\RaceCourse\Mark;
use App\Domain\RaceCourse\MarkKind;
use App\Domain\RaceCourse\Shape;
use App\Domain\RaceCourse\Side;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CoursePresets::class)]
#[CoversClass(Course::class)]
#[CoversClass(Shape::class)]
final class CoursePresetsTest extends TestCase
{
    private const string ANNEX_S = __DIR__.'/../../../../data/rcv-2025-2028/md/annexe-s-instructions-de-course-types.md';

    /**
     * Every row of the tables of RCV Annex S: "| L2 | Départ -1 – 2t/2b - 1 - Arrivée |".
     *
     * @return iterable<string, array{Shape, int, string}>
     */
    public static function annexS(): iterable
    {
        preg_match_all('/^\| (L|LA|W|WA|TL|TW)(\d) \| (Départ.+Arrivée) \|$/mu', (string) file_get_contents(self::ANNEX_S), $rows, \PREG_SET_ORDER);
        self::assertCount(18, $rows, 'six courses of Annex S, from 2 to 4 laps');
        foreach ($rows as [, $signal, $laps, $order]) {
            // the table mixes hyphens and en dashes, with or without spaces
            yield $signal.$laps => [Shape::from($signal), (int) $laps, (string) preg_replace('/\s*[-–]\s*/u', ' – ', $order)];
        }
    }

    #[DataProvider('annexS')]
    public function testAnnexSCoursesFollowTheRoundingOrderOfTheAnnex(Shape $shape, int $laps, string $order): void
    {
        $course = CoursePresets::build($shape, $laps);

        self::assertSame($order, $course->roundingOrder());
        self::assertSame($shape->value.$laps, $course->name);
    }

    public function testTheFinishOfAnAnnexSCourseIsWhereItsSignalSays(): void
    {
        self::assertSame(LinePosition::Leeward, CoursePresets::build(Shape::L, 2)->finish->position);
        self::assertSame(LinePosition::Windward, CoursePresets::build(Shape::WA, 3)->finish->position);
        self::assertSame(LinePosition::Leeward, CoursePresets::build(Shape::TL, 2)->finish->position);
        self::assertSame(LinePosition::Windward, CoursePresets::build(Shape::TW, 4)->finish->position);
        self::assertSame(LinePosition::Leeward, CoursePresets::build(Shape::TW, 4)->start->position);
    }

    public function testGatesAndOffsetMarksAreMarksOfTheirOwnKind(): void
    {
        $course = CoursePresets::build(Shape::LA, 3);

        self::assertSame(['1' => MarkKind::Mark, '1a' => MarkKind::Offset, '2t/2b' => MarkKind::Gate], self::kinds($course));
        self::assertSame('Marques à laisser à bâbord ; porte 2t/2b : passer entre les marques et contourner l’une ou l’autre.', $course->sides());
        // the offset mark lies to port of the windward mark, where boats turn after rounding it to port
        self::assertLessThan($course->marks[0]->at->x, $course->marks[1]->at->x);
    }

    /**
     * The examples of data/divers/schemas-de-parcours.pdf.
     */
    public function testTheShapesOfTheCourseSchemas(): void
    {
        $windwardLeeward = CoursePresets::build(Shape::WindwardLeeward, 2);
        self::assertSame('Départ – 1 – 2 – 1 – 2 – Arrivée', $windwardLeeward->roundingOrder());
        self::assertSame(LinePosition::Windward, $windwardLeeward->finish->position);

        $triangle = CoursePresets::build(Shape::Triangle4590, 2);
        self::assertSame('Départ – 1 – 2 – 3 – 1 – 3 – Arrivée', $triangle->roundingOrder());
        self::assertSame('Angles intérieurs : 1 : 45°, 2 : 90°, 3 : 45°.', $triangle->angles());
        self::assertSame('Angles intérieurs : 1 : 60°, 2 : 60°, 3 : 60°.', CoursePresets::build(Shape::Triangle60, 2)->angles());

        $outer = CoursePresets::build(Shape::Trapezoid, 2, 'Trapèze extérieur');
        self::assertSame('Départ – 1 – 2 – 3 – 2 – 3 – Arrivée', $outer->roundingOrder());
        self::assertSame(LinePosition::Reach, $outer->finish->position);
        self::assertSame('Angles intérieurs : 1 : 60°, 2 : 120°, 3 : 120°.', $outer->angles());

        $inner = CoursePresets::build(Shape::Trapezoid, 1, 'Trapèze intérieur', ['Départ', '1', '4', '1', '2', '3', 'Arrivée']);
        self::assertSame('Départ – 1 – 4 – 1 – 2 – 3 – Arrivée', $inner->roundingOrder());
        self::assertSame(['1', '4', '2', '3'], array_map(static fn (Mark $m): string => $m->label, $inner->marks));
        self::assertSame('trapeze-interieur', $inner->slug());
    }

    public function testAnOrderMayUseGatesAndOffsetMarksOfTheShape(): void
    {
        $course = CoursePresets::build(Shape::Trapezoid, 1, 'Trapèze porte', [' 1 ', '1A', '4B/4T', '1', '2', '3'], Side::Starboard, finish: LinePosition::Windward);

        self::assertSame('Départ – 1 – 1a – 4t/4b – 1 – 2 – 3 – Arrivée', $course->roundingOrder());
        self::assertSame(['1' => MarkKind::Mark, '1a' => MarkKind::Offset, '4t/4b' => MarkKind::Gate, '2' => MarkKind::Mark, '3' => MarkKind::Mark], self::kinds($course));
        self::assertSame('Marques à laisser à tribord ; porte 4t/4b : passer entre les marques et contourner l’une ou l’autre.', $course->sides());
        self::assertSame(LinePosition::Windward, $course->finish->position);
    }

    public function testAMarkTheShapeDoesNotHaveIsRefused(): void
    {
        $this->expectException(CourseException::class);
        $this->expectExceptionMessage('Marque inconnue « 5 » pour le parcours trapèze : 1, 2, 3, 4');

        CoursePresets::build(Shape::Trapezoid, 1, 'T', ['1', '5']);
    }

    public function testAnAnnexSCourseHasAtLeastTwoLaps(): void
    {
        $this->expectException(CourseException::class);

        CoursePresets::build(Shape::W, 1);
    }

    public function testACourseSurvivesItsJsonForm(): void
    {
        $course = CoursePresets::build(Shape::LA, 3);

        $copy = Course::fromArray(json_decode(json_encode($course->toArray(), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR));

        self::assertEquals($course, $copy);
    }

    /**
     * @return array<string, MarkKind>
     */
    private static function kinds(Course $course): array
    {
        return array_combine(array_map(static fn (Mark $m): string => $m->label, $course->marks), array_map(static fn (Mark $m): MarkKind => $m->kind, $course->marks));
    }
}
