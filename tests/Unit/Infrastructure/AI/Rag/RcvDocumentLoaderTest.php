<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI\Rag;

use App\Tests\Double\TestMediaUrls;
use App\Infrastructure\AI\Rag\RcvCorpus;
use App\Infrastructure\AI\Rag\RcvDocumentLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Store\Document\TextDocument;

#[CoversClass(RcvDocumentLoader::class)]
final class RcvDocumentLoaderTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../../../../Fixtures/rag';

    /**
     * @return list<TextDocument>
     */
    private function load(): array
    {
        return [...new RcvDocumentLoader(new RcvCorpus(self::FIXTURES.'/cas', self::FIXTURES.'/md', TestMediaUrls::create()))->load()];
    }

    public function testOneDocumentPerCaseAndPerAppendixRule(): void
    {
        $documents = $this->load();

        self::assertSame(
            ['Cas 2', 'Cas 81', 'Annexe C – C1', 'Annexe C – C2', 'Annexe C – C 44'],
            array_map(static fn (TextDocument $document): string => $document->getMetadata()['reference'], $documents),
        );
    }

    public function testCaseDocumentsCarryTheirRulesAndSummary(): void
    {
        $case = $this->load()[1];
        $metadata = $case->getMetadata();

        self::assertSame('cas', $metadata['type']);
        self::assertSame(81, $metadata['numero']);
        self::assertSame(['Règle 18.2(a)(2)', 'Règle 18.2(b)'], $metadata['regles']);
        self::assertStringStartsWith('Quand un bateau ayant droit', $metadata['resume']);
        self::assertStringStartsWith("Cas 81\nRègles : Règle 18.2(a)(2), Règle 18.2(b)", $case->getContent());
        self::assertSame($case->getContent(), $metadata->getText(), 'full text is searchable');
        self::assertStringNotContainsString('![', $case->getContent(), 'no image URL in what is embedded');
    }

    public function testAppendixDocumentsAreIntroducedByTheirAppendix(): void
    {
        $rule = $this->load()[3];
        $metadata = $rule->getMetadata();

        self::assertSame('annexe', $metadata['type']);
        self::assertSame('C', $metadata['annexe']);
        self::assertSame('rcv-C2', $metadata['ancre']);
        self::assertStringStartsWith("Annexe C – Règles de course match racing\n\n## C2.", $rule->getContent());
    }

    public function testIdsAreStableAcrossIndexings(): void
    {
        $ids = static fn (array $documents): array => array_map(static fn (TextDocument $document): string => (string) $document->getId(), $documents);

        self::assertSame($ids($this->load()), $ids($this->load()));
        self::assertCount(5, array_unique($ids($this->load())));
    }
}
