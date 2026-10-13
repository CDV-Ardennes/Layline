<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI\Rag;

use App\Tests\Double\TestMediaUrls;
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
        $documents = new RcvDocumentLoader(new RcvCorpus(self::FIXTURES.'/cas', self::FIXTURES.'/md', TestMediaUrls::create()))->load();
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
}
