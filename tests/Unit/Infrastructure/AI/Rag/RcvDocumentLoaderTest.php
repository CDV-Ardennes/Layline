<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI\Rag;

use App\Infrastructure\AI\Rag\DocumentCorpus;
use App\Infrastructure\AI\Rag\RcvCorpus;
use App\Infrastructure\AI\Rag\RcvDocumentLoader;
use App\Tests\Double\TestMediaUrls;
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
        return iterator_to_array(new RcvDocumentLoader(
            new RcvCorpus(self::FIXTURES.'/cas', self::FIXTURES.'/md', TestMediaUrls::create()),
            new DocumentCorpus(DocumentCorpusTest::FIXTURES, TestMediaUrls::create()),
        )->load(), false);
    }

    public function testOneDocumentPerCasePerAppendixRuleAndPerPartOfADocumentSection(): void
    {
        $documents = $this->load();

        self::assertSame(
            [
                'Cas 2', 'Cas 81', 'Annexe C – C1', 'Annexe C – C2', 'Annexe C – C 44',
                'CC en course au large I', 'Directives CCA – Départ sous pavillon noir', 'Directives CCA – Vérifier les classements',
                // F.4 has no text of its own; F.4.9 is long: two parts
                'Manuel du juge F', 'Manuel du juge F.4.8', 'Manuel du juge F.4.9', 'Manuel du juge F.4.9', 'Manuel du juge I',
            ],
            array_map(static fn (TextDocument $document): string => $document->getMetadata()['reference'], $documents),
        );
    }

    public function testDocumentSectionsAreIntroducedByTheirDocumentAndParents(): void
    {
        $section = $this->load()[9];
        $metadata = $section->getMetadata();

        self::assertSame('document', $metadata['type']);
        self::assertSame('manuel-du-juge', $metadata['document']);
        self::assertSame('Vidéo', $metadata['titre']);
        self::assertSame('Guide, 2026-01', $metadata['statut']);
        self::assertSame(['jury'], $metadata['roles']);
        self::assertNull($metadata['avertissement']);
        self::assertStringStartsWith("Manuel des juges internationaux 2025-2028\nF L’instruction\nF.4 Conduite des instructions\n\n#### F.4.8 Vidéo", $section->getContent());
        self::assertStringNotContainsString('![', $section->getContent(), 'no image URL in what is embedded');
        self::assertStringContainsString('[!schema] Bateau jury', $section->getContent(), 'diagram descriptions are searchable');
    }

    public function testLongSectionsAreSplitIntoPartsStartingWithTheirHeading(): void
    {
        [$first, $second] = [$this->load()[10], $this->load()[11]];

        self::assertSame([1, 2], [$first->getMetadata()['partie'], $second->getMetadata()['partie']]);
        self::assertStringContainsString("#### F.4.9 Témoins {#manuel-du-juge-F.4.9}\n\nLe jury", $second->getContent());
        self::assertStringContainsString('Paragraphe 1.', $first->getContent());
        self::assertStringNotContainsString('Paragraphe 20.', $first->getContent());
        self::assertStringContainsString('Paragraphe 20.', $second->getContent());
        self::assertLessThanOrEqual(500, preg_match_all('/\S+/', $first->getContent()));
    }

    public function testOldDocumentsKeepTheirWarning(): void
    {
        self::assertStringStartsWith('Texte de 2007', $this->load()[5]->getMetadata()['avertissement']);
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
        self::assertCount(13, array_unique($ids($this->load())));
    }
}
