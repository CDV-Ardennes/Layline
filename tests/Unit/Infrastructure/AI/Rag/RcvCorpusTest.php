<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI\Rag;

use App\Tests\Double\TestMediaUrls;
use App\Infrastructure\AI\Rag\RcvCorpus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(RcvCorpus::class)]
final class RcvCorpusTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../../../../Fixtures/rag';

    private RcvCorpus $corpus;

    protected function setUp(): void
    {
        $this->corpus = new RcvCorpus(self::FIXTURES.'/cas', self::FIXTURES.'/md', TestMediaUrls::create());
    }

    public function testItReadsTheCasesByNumber(): void
    {
        self::assertSame([2, 81], array_keys($this->corpus->cases()));

        $case = $this->corpus->case(81);
        self::assertNotNull($case);
        self::assertSame('Cas 81', $case->reference());
        self::assertSame(['Règle 18.2(a)(2)', 'Règle 18.2(b)'], $case->rules);
        self::assertStringStartsWith('Quand un bateau ayant droit', $case->summary);
        self::assertStringStartsWith('# Cas 81', $case->markdown);
        self::assertStringContainsString('![Cas 81 – schéma](/media/livre-des-cas-ws-2025-2028/cas/images/cas-081-1.png)', $case->markdown);
        self::assertStringNotContainsString('page:', $case->markdown);
        self::assertNull($this->corpus->case(16));
    }

    public function testItSplitsTheAppendicesPerRule(): void
    {
        $references = array_map(static fn ($section): string => $section->reference(), $this->corpus->annexSections());

        self::assertSame(['C1', 'C2', 'C 44'], $references);
        self::assertSame(['C1', 'C2', 'C 44'], $this->corpus->annexReferences('C'));
        self::assertSame(['C1', 'C2', 'C 44'], $this->corpus->annexReferences('Annexe C'));
    }

    #[TestWith(['C2.3'])]
    #[TestWith(['c2.3(a)'])]
    #[TestWith(['Annexe C2.3'])]
    public function testItCutsASubRuleOutOfItsSection(string $reference): void
    {
        $rule = $this->corpus->annexRule($reference);

        self::assertNotNull($rule);
        self::assertSame('C2.3', $rule->title);
        self::assertStringStartsWith('**C2.3** Ajouter', $rule->markdown);
        self::assertStringNotContainsString('C2.4', $rule->markdown);
        self::assertSame('Annexe C – Règles de course match racing', $rule->annexTitle);
    }

    public function testItReadsAWholeRule(): void
    {
        $rule = $this->corpus->annexRule('C2');

        self::assertNotNull($rule);
        self::assertStringContainsString('**C2.1**', $rule->markdown);
        self::assertStringContainsString('**C2.4**', $rule->markdown);
    }

    #[TestWith(['C 44.2'])]
    #[TestWith(['C44.2'])]
    #[TestWith(['annexe C 44.2(a)'])]
    public function testItReadsAnRcvRuleRestatedByTheAppendix(string $reference): void
    {
        $rule = $this->corpus->annexRule($reference);

        self::assertNotNull($rule);
        self::assertSame('C 44.2', $rule->title);
        self::assertStringStartsWith('**44.2** Le tour comprend', $rule->markdown);
        self::assertStringNotContainsString('44.1', $rule->markdown);
    }

    #[TestWith(['18'])]
    #[TestWith(['44'])]
    #[TestWith(['C9'])]
    #[TestWith(['C2.9'])]
    #[TestWith(['n’importe quoi'])]
    public function testUnknownOrCoreRulesAreNotAppendixRules(string $reference): void
    {
        self::assertNull($this->corpus->annexRule($reference));
    }
}
