<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Reference;

use App\Infrastructure\Reference\DefinedTerms;
use App\Infrastructure\Reference\RuleBook;
use App\Tests\Double\TestMediaUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(DefinedTerms::class)]
final class DefinedTermsTest extends TestCase
{
    private const string ENGAGEMENT = 'def-route-libre-derriere-et-route-libre-devant-engagement';

    private DefinedTerms $terms;

    protected function setUp(): void
    {
        $this->terms = new DefinedTerms(new RuleBook(RuleBookTest::FIXTURES, TestMediaUrls::create()));
    }

    #[TestWith(['engagés', self::ENGAGEMENT])]
    #[TestWith(['engagé', self::ENGAGEMENT])]
    #[TestWith(['Engagement', self::ENGAGEMENT])] // « Engagement : Voir Route libre derrière… »
    #[TestWith(['route libre devant', self::ENGAGEMENT])]
    #[TestWith(['zone,', 'def-zone'])]
    #[TestWith(['zones', 'def-zone'])]
    #[TestWith(['bords', 'def-bord-tribord-ou-babord'])]
    #[TestWith(['bâbord', 'def-bord-tribord-ou-babord'])]
    #[TestWith(['place à la marque', 'def-place-a-la-marque'])]
    #[TestWith(['place', 'def-place'])]
    #[TestWith(['au vent', 'def-sous-le-vent-et-au-vent'])] // « Au vent : Voir Sous le vent et au vent. »
    #[TestWith(['sous le vent', 'def-sous-le-vent-et-au-vent'])]
    public function testAnItalicFormOpensItsDefinition(string $italic, string $definition): void
    {
        self::assertSame($definition, $this->terms->definition($italic));
    }

    #[TestWith(['courir'])]
    #[TestWith(['engagement total'])]
    #[TestWith(['RIPAM'])]
    public function testAnyOtherItalicIsNoDefinedTerm(string $italic): void
    {
        self::assertNull($this->terms->definition($italic));
    }

    public function testApostrophesAndPunctuationDoNotMatter(): void
    {
        self::assertSame(DefinedTerms::normalize('se maintenir à l’écart'), DefinedTerms::normalize("*se maintenir à l'écart,*"));
        // a definition missing from the book has no form
        self::assertNull($this->terms->definition('se maintient à l’écart'));
    }
}
