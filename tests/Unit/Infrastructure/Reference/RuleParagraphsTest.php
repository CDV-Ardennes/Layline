<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Reference;

use App\Infrastructure\Reference\Paragraph;
use App\Infrastructure\Reference\RuleBook;
use App\Infrastructure\Reference\RuleParagraphs;
use App\Tests\Double\TestMediaUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(RuleParagraphs::class)]
#[CoversClass(Paragraph::class)]
final class RuleParagraphsTest extends TestCase
{
    private RuleBook $book;

    protected function setUp(): void
    {
        $this->book = new RuleBook(RuleBookTest::FIXTURES, TestMediaUrls::create());
    }

    public function testItSplitsARuleIntoItsParagraphs(): void
    {
        self::assertSame(['(a)', '(a)(1)', '(a)(2)', '(b)', '(c)', '(d)', '(e)'], $this->paragraphs('rcv-18.2')->paths());
    }

    public function testAParagraphKeepsTheLeadInItCompletes(): void
    {
        [$leadIns, $blocks] = $this->cited('rcv-18.2', '(a)(1)');

        self::assertSame(['(a) Quand le premier de deux bateaux atteint la *zone,*'], $leadIns);
        self::assertCount(1, $blocks);
        self::assertStringStartsWith('(1) si les bateaux sont *engagés*, le bateau à l’extérieur', $blocks[0][0]);
    }

    public function testTheCasesAndTheClosingSentenceOfTheParentAreNotPartOfAParagraph(): void
    {
        [, $blocks] = $this->cited('rcv-18.2', '(a)(2)');

        self::assertCount(1, $blocks);
        self::assertStringNotContainsString('[!cas]', $blocks[0][0]);
        self::assertStringNotContainsString('Quand un bateau est tenu de donner', $blocks[0][0]);
    }

    public function testTheClosingSentenceBelongsToTheParagraphItCloses(): void
    {
        [, $blocks] = $this->cited('rcv-18.2', '(a)');

        self::assertSame([0, 1, 1, 0], array_column($blocks, 1));
        self::assertStringStartsWith('Quand un bateau est tenu de donner la *place à la marque*', $blocks[3][0]);
    }

    /**
     * @param list<non-empty-string> $leadIns
     * @param non-empty-string       $start
     */
    #[TestWith(['rcv-60.2', '(b)(3)', ['(b) Cependant, si'], '(3) l’incident n’a pas été observé'])]
    #[TestWith(['rcv-44.1', '(b)', ['Un bateau peut effectuer une pénalité de deux tours'], '(b) si le bateau a causé une blessure'])]
    #[TestWith(['rcv-18.1', '(a)(1)', ['(a) La règle 18 s’applique entre des bateaux'], '(1) entre des bateaux sur des *bords* opposés'])]
    public function testTheLeadInsOfTheExamples(string $rule, string $path, array $leadIns, string $start): void
    {
        [$actualLeadIns, $blocks] = $this->cited($rule, $path);

        self::assertCount(\count($leadIns), $actualLeadIns);
        foreach ($leadIns as $index => $leadIn) {
            self::assertStringStartsWith($leadIn, $actualLeadIns[$index]);
        }
        self::assertStringStartsWith($start, $blocks[0][0]);
    }

    public function testAParagraphAfterACompleteSentenceIsReadAlone(): void
    {
        [$leadIns] = $this->cited('rcv-18.2', '(c)');

        self::assertSame([], $leadIns);
    }

    public function testARuleWithoutParagraphsIsItsWholeTextWithoutItsCallouts(): void
    {
        $blocks = $this->paragraphs('rcv-10')->blocksOfAll();

        self::assertSame([['Quand des bateaux sont sur des *bords* opposés, un bateau *bâbord* doit *se maintenir à l’écart* d’un bateau *tribord*.', 0]], $blocks);
    }

    public function testAParagraphOfAnAppendixRuleWrittenInBold(): void
    {
        $text = $this->paragraphs('rcv-C2.3')->blocksOfAll();

        self::assertCount(1, $text);
        self::assertStringStartsWith('Ajouter à la définition de *Route normale*', $text[0][0]);
        self::assertSame([], $this->paragraphs('rcv-P2.1')->paths());
    }

    public function testALetterAfterHIsALetterNotARomanNumeral(): void
    {
        $paragraphs = RuleParagraphs::parse("(g) un.\n\n(h) deux.\n\n(i) trois.\n\n(1) quatre.\n\n(ii) cinq.");

        self::assertSame(['(g)', '(h)', '(i)', '(i)(1)', '(i)(1)(ii)'], $paragraphs->paths());
    }

    #[TestWith(['(a) Quand le premier de deux bateaux atteint la *zone,*', false])]
    #[TestWith(['(b) Cependant, si', false])]
    #[TestWith(['L’acceptation des *règles* comprend l’accord', false])]
    #[TestWith(['(d) les bateaux sont tenus de faire :', false])]
    #[TestWith(['sa pénalité doit être une pénalité de deux tours selon la règle 44.2.', true])]
    #[TestWith(['(a) d’être régi par les *règles* ;', true])]
    public function testWhetherAParagraphEndsASentence(string $text, bool $ends): void
    {
        self::assertSame($ends, RuleParagraphs::endsSentence($text));
    }

    private function paragraphs(string $key): RuleParagraphs
    {
        $rule = $this->book->rule($key);
        self::assertNotNull($rule, $key);

        return RuleParagraphs::parse($rule->markdown);
    }

    /**
     * @return array{list<string>, list<array{string, int}>} lead-ins, blocks
     */
    private function cited(string $key, string $path): array
    {
        $paragraphs = $this->paragraphs($key);
        $found = $paragraphs->find($path);
        self::assertNotNull($found, $key.$path);
        [$ancestors, $paragraph] = $found;

        return [$paragraphs->leadIns($ancestors), RuleParagraphs::blocksOf($paragraph, 0)];
    }
}
