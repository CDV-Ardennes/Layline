<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI\Rag;

use App\Tests\Double\TestMediaUrls;
use App\Infrastructure\AI\Rag\DocumentCorpus;
use App\Infrastructure\AI\Rag\RcvCorpus;
use App\Infrastructure\AI\Rag\RcvDocumentLoader;
use App\Infrastructure\AI\Rag\RcvSearch;
use App\Infrastructure\AI\Rag\RechercherTool;
use App\Tests\Double\KeywordVectorizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Store\InMemory\Store;

#[CoversClass(RcvSearch::class)]
#[CoversClass(RechercherTool::class)]
final class RechercherToolTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../../../../Fixtures/rag';

    private RechercherTool $tool;

    protected function setUp(): void
    {
        $vectorizer = new KeywordVectorizer();
        $store = new Store();
        $documents = new RcvDocumentLoader(
            new RcvCorpus(self::FIXTURES.'/cas', self::FIXTURES.'/md', TestMediaUrls::create()),
            new DocumentCorpus(DocumentCorpusTest::FIXTURES, TestMediaUrls::create()),
        )->load();
        $store->add($vectorizer->vectorize([...$documents]));

        $this->tool = new RechercherTool(new RcvSearch($store, $vectorizer));
    }

    public function testCasesComeWithTheirSummaryAndHowToReadThem(): void
    {
        $result = ($this->tool)('bateau qui dépasse la position bout au vent à la marque dans la zone');

        self::assertStringStartsWith('1. Cas 81 (règles : Règle 18.2(a)(2), Règle 18.2(b))', $result);
        self::assertStringContainsString('cesse de s’appliquer', $result);
        self::assertStringContainsString('→ lire_cas(81)', $result);
    }

    public function testAppendixRulesComeWithAnExtractAndTheirReference(): void
    {
        $result = ($this->tool)('quand un bateau finit en match racing');

        self::assertStringContainsString('Annexe C – C2', $result);
        self::assertStringContainsString('→ lire_annexe("C2")', $result);
    }

    public function testAnExactWordIsEnoughToFindARule(): void
    {
        // no keyword of the vectorizer: only the full-text part can find it
        self::assertStringContainsString('Annexe C – C1', ($this->tool)('Terminologie'));
    }

    public function testAnUnknownTypeSearchesEverywhere(): void
    {
        self::assertStringContainsString('Cas 81', ($this->tool)('marque zone', 'n’importe quoi'));
    }

    public function testDocumentSectionsComeWithTheirStandingAndHowToReadThem(): void
    {
        $result = ($this->tool)('pavillon noir première procédure', 'document');

        self::assertStringStartsWith('1. Directives CCA – Départ sous pavillon noir (Directive FFVoile, 2026-01)', $result);
        self::assertStringContainsString('Lors d’une première procédure de départ', $result);
        self::assertStringNotContainsString('{#', $result, 'the extract starts after the heading');
        self::assertStringContainsString('→ lire_document("Directives CCA – Départ sous pavillon noir")', $result);
    }

    public function testOldDocumentsShowTheirWarning(): void
    {
        self::assertStringContainsString("\n   Avertissement : Texte de 2007", ($this->tool)('équipements de sécurité directeur de course', 'document'));
    }

    public function testPartsOfALongSectionAreListedOnce(): void
    {
        self::assertSame(1, substr_count(($this->tool)('témoin preuves instruction', 'document'), 'Manuel du juge F.4.9'.' – Témoins'));
    }

    public function testTheRoleKeepsOnlyDocumentsWrittenForIt(): void
    {
        $result = ($this->tool)('jury instruction vidéo témoins classements', 'document', 'comite-technique');

        self::assertStringContainsString('Directives CCA', $result);
        self::assertStringNotContainsString('Manuel du juge', $result);
    }

    public function testTheTypeKeepsOnlyCases(): void
    {
        $result = ($this->tool)('marque zone vent', 'cas');

        self::assertStringNotContainsString('lire_document', $result);
        self::assertStringNotContainsString('lire_annexe', $result);
    }
}
