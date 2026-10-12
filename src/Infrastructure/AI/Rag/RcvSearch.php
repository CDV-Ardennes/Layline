<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Rag;

use Symfony\AI\Store\Document\Metadata;
use Symfony\AI\Store\Document\VectorizerInterface;
use Symfony\AI\Store\Query\TextQuery;
use Symfony\AI\Store\Query\VectorQuery;
use Symfony\AI\Store\StoreInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hybrid search over cases and appendices: semantic (pgvector) + full-text (French), merged by
 * reciprocal rank fusion.
 *
 * Not the store's HybridQuery: in symfony/ai-postgres-store 0.14 it requires every query word to
 * be present (plainto_tsquery in the WHERE clause) and cannot filter on metadata.
 */
final class RcvSearch
{
    public const array TYPES = ['cas', 'annexe'];
    private const int CANDIDATES = 15;
    private const int RRF_K = 60;

    public function __construct(
        #[Autowire(service: 'ai.store.postgres.rcv')]
        private readonly StoreInterface $store,
        #[Autowire(service: 'ai.vectorizer.mistral')]
        private readonly VectorizerInterface $vectorizer,
    ) {
    }

    /**
     * @param 'cas'|'annexe'|null $type
     *
     * @return list<Metadata> best documents first
     */
    public function search(string $query, ?string $type = null, int $limit = 5): array
    {
        $scores = $documents = [];

        $vectorOptions = ['limit' => self::CANDIDATES];
        if (null !== $type) {
            $vectorOptions += ['where' => "metadata->>'type' = :type", 'params' => ['type' => $type]];
        }
        $vector = $this->vectorizer->vectorize($query);
        $rank = 0;
        foreach ($this->store->query(new VectorQuery($vector), $vectorOptions) as $document) {
            $id = (string) $document->getId();
            $documents[$id] = $document->getMetadata();
            $scores[$id] = ($scores[$id] ?? 0) + 1 / (self::RRF_K + ++$rank);
        }

        $words = self::words($query);
        if ([] !== $words) {
            $rank = 0;
            // the text query cannot filter on metadata: over-fetch, then filter here
            foreach ($this->store->query(new TextQuery($words), ['limit' => 3 * self::CANDIDATES]) as $document) {
                if (null !== $type && $type !== ($document->getMetadata()['type'] ?? null)) {
                    continue;
                }
                $id = (string) $document->getId();
                $documents[$id] = $document->getMetadata();
                $scores[$id] = ($scores[$id] ?? 0) + 1 / (self::RRF_K + ++$rank);
            }
        }

        arsort($scores);

        return array_values(array_map(static fn (string $id): Metadata => $documents[$id], \array_slice(array_keys($scores), 0, $limit)));
    }

    /**
     * Words searched in full text, OR-combined (each one becomes its own tsquery).
     *
     * @return list<string>
     */
    private static function words(string $query): array
    {
        preg_match_all('/[\p{L}\p{N}]+(?:[.\'’][\p{L}\p{N}]+)*/u', $query, $m);

        return array_values(array_unique(array_filter($m[0], static fn (string $word): bool => mb_strlen($word) > 2 || preg_match('/\d/', $word))));
    }
}
