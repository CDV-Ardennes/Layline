<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\RaceDocument;

use App\Domain\RaceDocument\Template;
use App\Domain\RaceDocument\TemplateClause;
use App\Infrastructure\AI\Rag\DocumentCorpus;
use App\Infrastructure\AI\Rag\DocumentSection;

/**
 * Notice of race and sailing instructions templates of data/divers/md (documents with status "modele"),
 * the same files the referee reads with lire_document.
 */
final class RaceDocumentTemplates
{
    public const string STATUS = 'modele';

    public function __construct(private readonly DocumentCorpus $corpus)
    {
    }

    /**
     * @param string $name slug or citation name, written loosely: "ic-type-vl", "IC type VL", "AC simplifié habitable"
     */
    public function get(string $name): ?Template
    {
        $document = $this->corpus->document($name);
        $sections = null === $document ? [] : $this->corpus->documentSections($document);
        if ([] === $sections || self::STATUS !== $sections[0]->status) {
            return null;
        }
        $keys = array_column(array_map(static fn (DocumentSection $s): array => [$s->reference, $s->key], $sections), 1, 0);

        return new Template(
            $sections[0]->document,
            $sections[0]->documentReference,
            $sections[0]->documentTitle,
            array_map(static fn (DocumentSection $s): TemplateClause => new TemplateClause(
                $s->key,
                $s->level,
                $s->number,
                $s->title,
                null === $s->parent ? null : $keys[$s->parent] ?? null,
                explode("\n", $s->markdown, 2)[1] ?? '',
            ), $sections),
        );
    }

    /**
     * @return array<string, string> slug => citation name of every template
     */
    public function names(): array
    {
        $names = [];
        foreach ($this->corpus->sections() as $section) {
            if (self::STATUS === $section->status) {
                $names[$section->document] ??= $section->documentReference;
            }
        }

        return $names;
    }
}
