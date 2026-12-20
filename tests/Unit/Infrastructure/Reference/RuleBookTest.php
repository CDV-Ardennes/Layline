<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Reference;

use App\Infrastructure\Reference\Rule;
use App\Infrastructure\Reference\RuleBook;
use App\Tests\Double\TestMediaUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RuleBook::class)]
#[CoversClass(Rule::class)]
final class RuleBookTest extends TestCase
{
    public const string FIXTURES = __DIR__.'/../../../Fixtures/reference/md';

    private RuleBook $book;

    protected function setUp(): void
    {
        $this->book = new RuleBook(self::FIXTURES, TestMediaUrls::create());
    }

    public function testARuleListsItsSubRulesInBookOrderIncludingThoseNumberedInBold(): void
    {
        $rule = $this->book->rule('rcv-18');

        self::assertNotNull($rule);
        self::assertSame('RCV 18', $rule->label);
        self::assertSame('18 Place à la marque', $rule->heading());
        self::assertNull($rule->parent);
        // « **18.4** **Empanner dans la zone** » is written after the heading of 18.3, but belongs to 18
        self::assertSame(['rcv-18.1', 'rcv-18.2', 'rcv-18.3', 'rcv-18.4'], $rule->children);
    }

    public function testASubRuleNumberedInBoldHasItsTitleAndItsOwnText(): void
    {
        $rule = $this->book->rule('rcv-18.4');

        self::assertNotNull($rule);
        self::assertSame('Empanner dans la zone', $rule->title);
        self::assertSame('rcv-18', $rule->parent);
        self::assertStringStartsWith('Quand un bateau prioritaire *engagé*', $rule->markdown);
        self::assertStringNotContainsString('18.4', (string) $this->book->rule('rcv-18.3')?->markdown);
    }

    public function testTheRulesOfAnAppendixCarryItsLetter(): void
    {
        $appendix = $this->book->rule('rcv-annexe-p');
        self::assertNotNull($appendix);
        self::assertSame('Annexe P', $appendix->label);
        self::assertSame('Annexe P – Procédures spéciales pour la règle 42', $appendix->heading());
        self::assertSame(['rcv-P1', 'rcv-P2', 'rcv-P3', 'rcv-P4'], $appendix->children);

        $rule = $this->book->rule('rcv-P2.1');
        self::assertNotNull($rule);
        self::assertSame('Annexe P2.1', $rule->label);
        self::assertSame(['P2 Pénalités'], array_map(static fn (Rule $r): string => $r->heading(), array_slice($this->book->ancestors($rule), 1)));
    }

    public function testAnAppendixRuleNumberedInBoldIsCutOutOfItsParent(): void
    {
        $rule = $this->book->rule('rcv-C2.3');

        self::assertNotNull($rule);
        self::assertSame('Annexe C2.3', $rule->label);
        self::assertSame('rcv-C2', $rule->parent);
        self::assertSame('', $rule->title);
        self::assertStringStartsWith('C2.3 Ajouter à la définition de Route normale', $rule->heading());
        self::assertStringStartsWith('Ajouter à la définition de *Route normale*', $rule->markdown);
        self::assertStringNotContainsString('C2.4', $rule->markdown);
    }

    public function testAnRcvRuleRestatedByAnAppendixIsKeptApartFromTheRcvRule(): void
    {
        $restated = $this->book->rule('rcv-C-18');

        self::assertNotNull($restated);
        self::assertSame('Annexe C 18', $restated->label);
        self::assertSame(['rcv-C-18.1', 'rcv-C-18.2'], $restated->children);
        self::assertSame('RCV 18', $this->book->rule('rcv-18')?->label);
    }

    public function testChaptersAndSectionsAreNoRules(): void
    {
        self::assertNull($this->book->rule('rcv-chapitre-2'));
        self::assertNull($this->book->rule('rcv-10')?->parent);
    }

    public function testItReadsTheDefinitions(): void
    {
        $definitions = $this->book->definitions();

        self::assertArrayHasKey('def-zone', $definitions);
        self::assertSame('Zone', $definitions['def-zone']->title);
        self::assertStringStartsWith('L’espace autour d’une *marque*', $definitions['def-zone']->markdown);
        self::assertArrayNotHasKey('rcv-definitions', $definitions);
    }
}
