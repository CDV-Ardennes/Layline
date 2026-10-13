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
 * Hybrid search over cases, appendices and referee documents: semantic (pgvector) + full-text (French), merged by
 * reciprocal rank fusion.
 *
 * Not the store's HybridQuery: in symfony/ai-postgres-store 0.14 it requires every query word to
 * be present (plainto_tsquery in the WHERE clause) and cannot filter on metadata.
 */
final class RcvSearch
{
    public const array TYPES = ['cas', 'annexe', 'document'];
    public const array ROLES = ['jury', 'comite-course', 'comite-technique'];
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
     * @param 'cas'|'annexe'|'document'|null                 $type
     * @param 'jury'|'comite-course'|'comite-technique'|null $role referee documents written for this role (cases and appendices always match)
     *
     * @return list<Metadata> best documents first
     */
    public function search(string $query, ?string $type = null, int $limit = 5, ?string $role = null): array
    {
        $scores = $documents = [];

        $where = $params = [];
        if (null !== $type) {
            $where[] = "metadata->>'type' = :type";
            $params['type'] = $type;
        }
        if (null !== $role) {
            $where[] = "(metadata->>'type' <> 'document' OR jsonb_exists(metadata->'roles', :role))";
            $params['role'] = $role;
        }
        $vectorOptions = ['limit' => self::CANDIDATES];
        if ([] !== $where) {
            $vectorOptions += ['where' => implode(' AND ', $where), 'params' => $params];
        }
        $vector = $this->vectorizer->vectorize($query);
        $rank = 0;
        foreach ($this->store->query(new VectorQuery($vector), $vectorOptions) as $document) {
            if (!self::matches($document->getMetadata(), $type, $role)) {
                continue; // stores without "where" support (in memory)
            }
            $id = (string) $document->getId();
            $documents[$id] = $document->getMetadata();
            $scores[$id] = ($scores[$id] ?? 0) + 1 / (self::RRF_K + ++$rank);
        }

        $words = self::words($query);
        if ([] !== $words) {
            $rank = 0;
            // the text query cannot filter on metadata: over-fetch, then filter here
            foreach ($this->store->query(new TextQuery($words), ['limit' => 5 * self::CANDIDATES]) as $document) {
                if (!self::matches($document->getMetadata(), $type, $role)) {
                    continue;
                }
                $id = (string) $document->getId();
                $documents[$id] = $document->getMetadata();
                $scores[$id] = ($scores[$id] ?? 0) + 1 / (self::RRF_K + ++$rank);
            }
        }

        arsort($scores);

        // parts of one long section count once, at the rank of the best one
        $results = [];
        foreach (array_keys($scores) as $id) {
            $results[(string) ($documents[$id]['reference'] ?? $id)] ??= $documents[$id];
        }

        return \array_slice(array_values($results), 0, $limit);
    }

    private static function matches(Metadata $metadata, ?string $type, ?string $role): bool
    {
        return (null === $type || $type === ($metadata['type'] ?? null))
            && (null === $role || 'document' !== ($metadata['type'] ?? null) || \in_array($role, (array) ($metadata['roles'] ?? []), true));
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
