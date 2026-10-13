<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Rag;

use Symfony\AI\Store\Document\LoaderInterface;
use Symfony\AI\Store\Document\Metadata;
use Symfony\AI\Store\Document\TextDocument;
use Symfony\Component\Uid\Uuid;

/**
 * Feeds the "rcv" indexer: one document per case, one document per appendix rule, one or more
 * documents per section of the referee documents (long sections are split into parts).
 *
 * Ids are stable (UUID v5), so indexing again updates the documents instead of duplicating them.
 */
final class RcvDocumentLoader implements LoaderInterface
{
    private const string NAMESPACE = '2f1f0c4e-5d8a-4c3e-9a51-7b3d6e0a9c11';
    /** words of a part of a long section: embeddings of a whole chapter say little */
    private const int PART_WORDS = 450;

    public function __construct(
        private readonly RcvCorpus $corpus,
        private readonly DocumentCorpus $documents,
    ) {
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

        foreach ($this->documents->sections() as $section) {
            $context = implode("\n", [$section->documentTitle, ...$section->breadcrumb]);
            foreach (self::parts(self::withoutImages($section->markdown)) as $i => $part) {
                yield $this->document('document:'.$section->reference.'#'.$i, $context."\n\n".$part, [
                    'type' => 'document',
                    'reference' => $section->reference,
                    'document' => $section->document,
                    'titre' => $section->title,
                    'statut' => $section->standing(),
                    'roles' => $section->roles,
                    'avertissement' => $section->warning,
                    'partie' => $i + 1,
                    'source' => $section->source,
                ]);
            }
        }
    }

    /**
     * A long section cut at paragraphs into parts of about PART_WORDS words, each one starting with the
     * section heading; none for a section without text.
     *
     * @return list<string>
     */
    private static function parts(string $markdown): array
    {
        [$heading, $body] = array_pad(explode("\n", $markdown, 2), 2, '');
        if ('' === trim($body)) {
            return []; // a chapter heading directly followed by its first section: nothing to search
        }
        $parts = [];
        $current = '';
        foreach (preg_split('/\n{2,}/', trim($body)) ?: [] as $paragraph) {
            if ('' !== $current && preg_match_all('/\S+/', $current.' '.$paragraph) > self::PART_WORDS) {
                $parts[] = $current;
                $current = '';
            }
            $current = '' === $current ? $paragraph : $current."\n\n".$paragraph;
        }
        $parts[] = $current;

        return array_map(static fn (string $part): string => trim($heading."\n\n".$part), $parts);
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
