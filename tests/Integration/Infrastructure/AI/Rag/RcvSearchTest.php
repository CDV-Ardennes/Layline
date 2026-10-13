<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\AI\Rag;

use App\Tests\Double\TestMediaUrls;
use App\Infrastructure\AI\Rag\DocumentCorpus;
use App\Infrastructure\AI\Rag\RcvCorpus;
use App\Infrastructure\AI\Rag\RcvDocumentLoader;
use App\Infrastructure\AI\Rag\RcvSearch;
use App\Tests\Double\KeywordVectorizer;
use App\Tests\Unit\Infrastructure\AI\Rag\DocumentCorpusTest;
use Symfony\AI\Store\ManagedStoreInterface;
use Symfony\AI\Store\StoreInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The real pgvector store (app_test database), with deterministic embeddings instead of Mistral.
 */
final class RcvSearchTest extends KernelTestCase
{
    private const string FIXTURES = __DIR__.'/../../../../Fixtures/rag';

    private StoreInterface&ManagedStoreInterface $store;
    private RcvSearch $search;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->store = self::getContainer()->get('ai.store.postgres.rcv');
        $this->store->drop();
        $this->store->setup(['vector_size' => 1024, 'index_method' => 'hnsw', 'index_opclass' => 'vector_cosine_ops']);

        $vectorizer = new KeywordVectorizer();
        $this->store->add($vectorizer->vectorize([...self::loader()->load()]));

        $this->search = new RcvSearch($this->store, $vectorizer);
    }

    private static function loader(): RcvDocumentLoader
    {
        return new RcvDocumentLoader(
            new RcvCorpus(self::FIXTURES.'/cas', self::FIXTURES.'/md', TestMediaUrls::create()),
            new DocumentCorpus(DocumentCorpusTest::FIXTURES, TestMediaUrls::create()),
        );
    }

    protected function tearDown(): void
    {
        $this->store->drop();
        parent::tearDown();
    }

    public function testIndexingTwiceDoesNotDuplicate(): void
    {
        $vectorizer = new KeywordVectorizer();
        $this->store->add($vectorizer->vectorize([...self::loader()->load()]));

        self::assertSame(13, $this->store->count());
    }

    public function testItFindsByMeaningAndByExactWords(): void
    {
        $references = static fn (array $results): array => array_map(static fn ($metadata) => $metadata['reference'], $results);

        self::assertSame('Cas 81', $references($this->search->search('position bout au vent à la marque dans la zone'))[0]);
        // French full text: "terminologie" only appears in C1
        self::assertContains('Annexe C – C1', $references($this->search->search('terminologie')));
    }

    public function testItFiltersByType(): void
    {
        foreach ($this->search->search('marque zone vent route', 'annexe') as $metadata) {
            self::assertSame('annexe', $metadata['type']);
        }
        foreach ($this->search->search('marque zone vent route', 'cas') as $metadata) {
            self::assertSame('cas', $metadata['type']);
        }
        self::assertNotEmpty($this->search->search('marque zone vent route', 'cas'));
    }

    public function testItFiltersDocumentsByRole(): void
    {
        $references = static fn (array $results): array => array_map(static fn ($metadata) => $metadata['reference'], $results);

        $forJury = $references($this->search->search('jury instruction témoins classements vent', 'document', 10, 'jury'));
        $forTechnicalCommittee = $references($this->search->search('jury instruction témoins classements vent', 'document', 10, 'comite-technique'));

        self::assertContains('Manuel du juge F.4.9', $forJury);
        self::assertNotContains('Manuel du juge F.4.9', $forTechnicalCommittee);
        self::assertContains('Directives CCA – Vérifier les classements', $forTechnicalCommittee);
    }

    public function testARoleDoesNotHideCasesNorAppendices(): void
    {
        $types = array_map(static fn ($metadata) => $metadata['type'], $this->search->search('marque zone vent route', null, 10, 'comite-technique'));

        self::assertContains('cas', $types);
        self::assertNotContains('document', array_slice($types, 0, 1), 'documents for other roles are filtered out, not cases');
    }
}
