<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Rag;

use Symfony\AI\Store\Document\LoaderInterface;
use Symfony\AI\Store\Document\Metadata;
use Symfony\AI\Store\Document\TextDocument;
use Symfony\Component\Uid\Uuid;

/**
 * Feeds the "rcv" indexer: one document per case, one document per appendix rule.
 *
 * Ids are stable (UUID v5), so indexing again updates the documents instead of duplicating them.
 */
final class RcvDocumentLoader implements LoaderInterface
{
    private const string NAMESPACE = '2f1f0c4e-5d8a-4c3e-9a51-7b3d6e0a9c11';

    public function __construct(private readonly RcvCorpus $corpus)
    {
    }

    /**
     * @return iterable<TextDocument>
     */
    public function load(?string $source = null, array $options = []): iterable
    {
        foreach ($this->corpus->cases() as $case) {
            $content = \sprintf("%s\nRègles : %s\n\n%s", $case->reference(), implode(', ', $case->rules), self::withoutImages($case->markdown));

            yield $this->document('cas:'.$case->number, $content, [
                'type' => 'cas',
                'reference' => $case->reference(),
                'numero' => $case->number,
                'regles' => $case->rules,
                'resume' => $case->summary,
                'source' => $case->source,
            ]);
        }

        foreach ($this->corpus->annexSections() as $section) {
            $content = $section->annexTitle."\n\n".self::withoutImages($section->markdown);

            yield $this->document('annexe:'.$section->source.'#'.$section->anchor, $content, [
                'type' => 'annexe',
                'reference' => 'Annexe '.$section->annex.' – '.$section->reference(),
                'annexe' => $section->annex,
                'titre' => $section->title,
                'ancre' => $section->anchor,
                'source' => $section->source,
            ]);
        }
    }

    /**
     * Image URLs carry no meaning for embeddings nor full-text search.
     */
    private static function withoutImages(string $markdown): string
    {
        return trim((string) preg_replace('/^!\[[^\]]*\]\([^)]*\)\n*/m', '', $markdown));
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function document(string $key, string $content, array $metadata): TextDocument
    {
        $metadata = new Metadata($metadata);
        $metadata->setText($content); // full-text part of the hybrid search

        return new TextDocument(Uuid::v5(Uuid::fromString(self::NAMESPACE), $key)->toRfc4122(), $content, $metadata);
    }
}
