<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Reference;

use App\Infrastructure\Reference\CitedReferences;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CitedReferences::class)]
final class CitedReferencesTest extends TestCase
{
    private CitedReferences $cited;

    protected function setUp(): void
    {
        $this->cited = new CitedReferences(ReferencesTest::create());
    }

    public function testItListsTheReferencesThatDoNotExist(): void
    {
        $answer = <<<'MD'
            Selon la règle 18.2(a)(1), le bateau à l’extérieur doit donner la *place à la marque*. La RCV 99.9 ne dit
            rien de plus, le cas 2 et le Cas 999 non plus. Voir aussi l’annexe Z.

            Sources : RCV 18.2(a)(1) ; Cas 2 ; Manuel du juge F.4.8 ; Manuel du juge Z.9 ; Cas 998.
            MD;

        self::assertSame(['Manuel du juge Z.9', 'Cas 998', 'RCV 99.9', 'annexe Z', 'Cas 999'], $this->cited->unknown($answer));
    }

    public function testAnAnswerCitingExistingReferencesOnlyHasNoUnknownOne(): void
    {
        self::assertSame([], $this->cited->unknown("La règle 10 et la règle 18 s’appliquent (Annexe C2.3).\n\nSources : Annexe P ; Directives CCA – Départ sous pavillon noir"));
    }

    public function testCodeIsNotCited(): void
    {
        $answer = "Voici les IC :\n\n```markdown\n# IC\n\nLa règle 99.9 est modifiée.\n```\n\nEt `RCV 98.1` aussi.";

        self::assertSame([], $this->cited->unknown($answer));
    }

    public function testAnUnknownReferenceIsListedOnce(): void
    {
        self::assertSame(['RCV 99.9'], $this->cited->unknown('RCV 99.9, puis RCV 99.9, puis rcv 99.9 ?'));
    }
}
