<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Rag;

use App\Infrastructure\Media\MediaUrls;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

use function Symfony\Component\String\u;

/**
 * Reads the referee documents of data/divers/md (judges manual, misconduct guide, CCA directives,
 * race management policies, sailing instruction templates…), split per anchored heading.
 */
final class DocumentCorpus
{
    /** how each status reads for the model and the referee */
    public const array STATUSES = [
        'regle-nationale' => 'Règlement FFVoile',
        'directive' => 'Directive FFVoile',
        'modele' => 'Modèle FFVoile',
        'recommandation' => 'Recommandation',
        'guide' => 'Guide',
        'charte' => 'Charte FFVoile',
    ];

    /** directory the image paths of the files are relative to, from data/ (keys of the media storage) */
    private const string MEDIA = 'divers/md';

    /** citation number at the start of a heading: "F.4.8", "§32", "Annexe B", "III", "12.3" */
    private const string NUMBER = '/^(Annexe [A-Z]|§?\d+(?:\.\d+)*|[A-Z](?:\.\d+)*|[IVX]+)\s+(.+)$/u';

    /** @var list<DocumentSection>|null */
    private ?array $sections = null;
    /** @var array<string, list<string>> document slug => names it can be called by */
    private array $names = [];

    public function __construct(
        #[Autowire('%kernel.project_dir%/data/divers/md')]
        private readonly string $directory,
        private readonly MediaUrls $media,
    ) {
    }

    /**
     * @return list<DocumentSection> in document order
     */
    public function sections(): array
    {
        if (null !== $this->sections) {
            return $this->sections;
        }

        $this->sections = [];
        foreach (glob($this->directory.'/*.md') ?: [] as $file) {
            if (!preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', (string) file_get_contents($file), $m)) {
                continue;
            }
            /** @var array<string, mixed> $meta */
            $meta = Yaml::parse($m[1]);
            $body = $m[2];
            // citation name, slug and aliases of the front matter ("manuel", "IC VL")
            $this->names[(string) $meta['document']] = array_values(array_unique(array_map(
                self::normalize(...),
                [(string) $meta['reference'], str_replace('-', ' ', (string) $meta['document']), ...array_map('strval', (array) ($meta['alias'] ?? []))],
            )));

            $parents = []; // level => [reference, heading]
            foreach (preg_split('/^(?=#{2,4} .+ \{#[^}]+\}$)/m', $body) ?: [] as $part) {
                if (!preg_match('/^(#{2,4}) (.+) \{#([^}]+)\}$/m', $part, $heading)) {
                    continue; // title and text before the first section
                }
                $level = \strlen($heading[1]);
                [$number, $title] = preg_match(self::NUMBER, $heading[2], $n) ? [$n[1], $n[2]] : ['', $heading[2]];
                $reference = '' === $number ? $meta['reference'].' – '.$title : $meta['reference'].' '.$number;

                $parents = array_filter($parents, static fn (int $parentLevel): bool => $parentLevel < $level, \ARRAY_FILTER_USE_KEY);
                $parent = [] === $parents ? null : end($parents);

                $this->sections[] = new DocumentSection(
                    (string) $meta['document'],
                    (string) $meta['reference'],
                    (string) $meta['titre'],
                    $reference,
                    $number,
                    $title,
                    $level,
                    null === $parent ? null : $parent[0],
                    array_values(array_map(static fn (array $p): string => $p[1], $parents)),
                    trim($this->media->resolve($part, self::MEDIA)),
                    (string) $meta['statut'],
                    array_values(array_map('strval', (array) ($meta['roles'] ?? []))),
                    (string) $meta['date'],
                    isset($meta['avertissement']) ? (string) $meta['avertissement'] : null,
                    basename($file),
                    (string) preg_replace('/^'.preg_quote($meta['document'].'-', '/').'/', '', $heading[3]),
                );
                $parents[$level] = [$reference, $heading[2]];
            }
        }

        return $this->sections;
    }

    /**
     * A section from its citation, written loosely: "Manuel du juge F.4.8", "manuel du juge §F.4.8",
     * "IC type VL 12.3", "Directives CCA pavillon noir", "Guide mauvaise conduite 32".
     */
    public function section(string $reference): ?DocumentSection
    {
        $wanted = self::normalize($reference);
        foreach ($this->sections() as $section) {
            if (self::normalize($section->reference) === $wanted) {
                return $section;
            }
        }

        // document named loosely ("manuel", "ic vl"), then the section by number, title or words of its title
        foreach ($this->documentsMatching($reference) as [$document, $rest]) {
            if ('' === $rest) {
                continue;
            }
            $sections = array_filter($this->sections(), static fn (DocumentSection $s): bool => $s->document === $document);
            foreach ($sections as $section) {
                if (self::normalize($section->number) === $rest || self::normalize($section->title) === $rest) {
                    return $section;
                }
            }
            $titled = array_values(array_filter($sections, static fn (DocumentSection $s): bool => str_contains(self::normalize($s->title), $rest)));
            if (1 === \count($titled)) {
                return $titled[0];
            }
        }

        return null;
    }

    /**
     * Sub-sections of a section, or top sections of a document ("Manuel du juge").
     *
     * @return list<DocumentSection>
     */
    public function children(string $reference): array
    {
        $section = $this->section($reference);
        if (null !== $section) {
            return array_values(array_filter($this->sections(), static fn (DocumentSection $s): bool => $s->parent === $section->reference));
        }

        foreach ($this->documentsMatching($reference) as [$document, $rest]) {
            if ('' === $rest) {
                return array_values(array_filter($this->sections(), static fn (DocumentSection $s): bool => $s->document === $document && null === $s->parent));
            }
        }

        return [];
    }

    /**
     * @return array<string, string> document slug => citation name ("manuel-du-juge" => "Manuel du juge")
     */
    public function documents(): array
    {
        $documents = [];
        foreach ($this->sections() as $section) {
            $documents[$section->document] ??= $section->documentReference;
        }

        return $documents;
    }

    /**
     * Slug of a document named loosely: "IC type VL", "ic vl", "ic-type-vl".
     */
    public function document(string $name): ?string
    {
        foreach ($this->documentsMatching($name) as [$document, $rest]) {
            if ('' === $rest) {
                return $document;
            }
        }

        return null;
    }

    /**
     * @return list<DocumentSection> sections of a document
     */
    public function documentSections(string $document): array
    {
        return array_values(array_filter($this->sections(), static fn (DocumentSection $s): bool => $s->document === $document));
    }

    /**
     * @return array<string, list<string>> document slug => normalized names it can be called by ("manuel du juge",
     *                                     "manuel"…)
     */
    public function names(): array
    {
        $this->sections();

        return $this->names;
    }

    /**
     * Documents whose name starts the reference, longest name first, with the rest of the reference.
     *
     * @return list<array{string, string}> document slug, normalized rest
     */
    private function documentsMatching(string $reference): array
    {
        $wanted = self::normalize($reference);
        $this->sections();
        $matches = [];
        foreach ($this->names as $document => $names) {
            foreach ($names as $prefix) {
                if ($wanted === $prefix || str_starts_with($wanted, $prefix.' ')) {
                    $matches[\strlen($prefix)] = [$document, trim(substr($wanted, \strlen($prefix)))];
                }
            }
        }
        krsort($matches);

        return array_values($matches);
    }

    /**
     * Lower case ASCII words: accents, "§", dashes, quotes and punctuation do not matter.
     */
    public static function normalize(string $text): string
    {
        $text = u($text)->ascii()->lower()->toString();
        $text = (string) preg_replace('/[^a-z0-9.()]+/', ' ', str_replace(["'", '§'], ' ', $text));

        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}
