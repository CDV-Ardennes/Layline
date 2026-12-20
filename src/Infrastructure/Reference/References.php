<?php
declare(strict_types=1);

namespace App\Infrastructure\Reference;

use App\Infrastructure\AI\Rag\DocumentCorpus;
use App\Infrastructure\AI\Rag\DocumentSection;
use App\Infrastructure\AI\Rag\RcvCorpus;

/**
 * Every reference an answer may cite, by key, and the official text of each: rules of the RCV and of its appendices
 * down to their paragraphs, cases, sections of the referee documents and definitions. The text always comes from the
 * source files, never from the model.
 *
 * Keys: "rcv-18", "rcv-18.2(a)(1)", "rcv-annexe-p", "rcv-C2.3", "rcv-B-44.2", "cas-2", "manuel-du-juge" (a
 * document), "manuel-du-juge-F.4.8" (its anchors), "def-zone".
 */
final class References
{
    private const string RCV = 'RCV 2025-2028';
    private const string CASE_BOOK = 'Livre des cas World Sailing 2025-2028';

    /** "RCV 18.2(a)(1)", "règle 18", "règles P2.1", "Annexe C2.3", "Annexe P" (assets/markdown.js resolves them the same way) */
    private const string RULE = '/^(?:r[eè]gles?|rcv)\s+([a-z]?\d+(?:\.\d+)*)((?:\s*\([a-z0-9]+\))*)$/iu';
    private const string APPENDIX = '/^annexe\s+([a-z])(\d+(?:\.\d+)*)?((?:\s*\([a-z0-9]+\))*)$/iu';
    private const string CASE = '/^cas\s+(\d+)$/iu';

    /** @var array{references: array<string, string>, documents: array<string, string>, sections: array<string, array<string, string>>, terms: array<string, string>}|null */
    private ?array $index = null;

    public function __construct(
        private readonly RuleBook $book,
        private readonly RcvCorpus $corpus,
        private readonly DocumentCorpus $documents,
        private readonly DefinedTerms $terms,
    ) {
    }

    /**
     * What the page needs to recognise a reference: every key with its citation, the names of the documents and
     * their sections, and the italic forms of the defined terms.
     *
     * @return array{references: array<string, string>, documents: array<string, string>, sections: array<string, array<string, string>>, terms: array<string, string>}
     */
    public function index(): array
    {
        if (null !== $this->index) {
            return $this->index;
        }

        $references = [];
        foreach ($this->book->rules() as $rule) {
            $references[$rule->key] = $rule->label;
            foreach (RuleParagraphs::parse($rule->markdown)->paths() as $path) {
                $references[$rule->key.$path] = $rule->label.$path;
            }
        }
        foreach ($this->corpus->cases() as $case) {
            $references['cas-'.$case->number] = $case->reference();
        }

        $documents = [];
        foreach ($this->documents->names() as $document => $names) {
            foreach ($names as $name) {
                $documents[$name] = $document;
            }
        }
        $sections = [];
        foreach ($this->documents->sections() as $section) {
            $references[$section->document] ??= $section->documentReference;
            $references[self::anchor($section)] = $section->reference;
            // « Manuel du juge F.4.8 », « Directives CCA – Départ sous pavillon noir »
            $sections[$section->document][DocumentCorpus::normalize($section->number)] ??= self::anchor($section);
            $sections[$section->document][DocumentCorpus::normalize($section->title)] ??= self::anchor($section);
        }
        foreach (array_keys($sections) as $document) {
            unset($sections[$document]['']); // a section without number
        }

        foreach ($this->book->definitions() as $definition) {
            $references[$definition->key] = $definition->title;
        }

        return $this->index = [
            'references' => $references,
            'documents' => $documents,
            'sections' => $sections,
            'terms' => $this->terms->forms(),
        ];
    }

    /**
     * The key of a reference written loosely, as the answer cites it: « règle 18 », « RCV 18.2(a)(1) »,
     * « Annexe C2.3 », « Cas 2 », « Manuel du juge F.4.8 »; null when it does not exist.
     */
    public function resolve(string $cited): ?string
    {
        $index = $this->index();
        $cited = trim((string) preg_replace('/\s+/u', ' ', $cited));

        if (preg_match(self::RULE, $cited, $m)) {
            $key = 'rcv-'.ucfirst($m[1]).self::path($m[2]);
        } elseif (preg_match(self::APPENDIX, $cited, $m, \PREG_UNMATCHED_AS_NULL)) {
            $key = null === $m[2]
                ? 'rcv-annexe-'.strtolower((string) $m[1])
                : 'rcv-'.strtoupper((string) $m[1]).$m[2].self::path((string) $m[3]);
        } elseif (preg_match(self::CASE, $cited, $m)) {
            $key = 'cas-'.(int) $m[1];
        } else {
            $key = $this->documentKey($cited);
        }

        return null !== $key && isset($index['references'][$key]) ? $key : null;
    }

    public function show(string $key): ?ReferenceText
    {
        if (!isset($this->index()['references'][$key])) {
            return null;
        }

        return match (true) {
            str_starts_with($key, 'rcv-') => $this->rule($key),
            str_starts_with($key, 'cas-') => $this->case((int) substr($key, 4)),
            str_starts_with($key, 'def-') => $this->definition($key),
            default => $this->document($key),
        };
    }

    private function rule(string $key): ?ReferenceText
    {
        $rule = $this->book->rule($key);
        if (null === $rule) {
            return $this->paragraph($key);
        }

        $breadcrumb = array_map(static fn (Rule $ancestor): string => $ancestor->heading(), $this->book->ancestors($rule));
        if ([] !== $rule->children) {
            // a rule with sub-rules: their titles, each opening its own text
            $children = [];
            foreach ($rule->children as $child) {
                $children[] = ['key' => $child, 'label' => $this->book->rule($child)?->heading() ?? $child];
            }

            return new ReferenceText($key, $rule->label, $rule->title, $breadcrumb, [], [], $children, self::RCV);
        }

        // the whole rule is the paragraph: « RCV 10 », « RCV 18.2 »
        return new ReferenceText($key, $rule->label, $rule->title, $breadcrumb, [], RuleParagraphs::parse($rule->markdown)->blocksOfAll(), [], self::RCV);
    }

    /**
     * « RCV 18.2(a)(1) »: the paragraph only, under the headings of its rule, with the lead-in it completes.
     */
    private function paragraph(string $key): ?ReferenceText
    {
        if (!preg_match('/^(.+?)((?:\([a-z0-9]+\))+)$/', $key, $m) || null === ($rule = $this->book->rule($m[1]))) {
            return null;
        }
        $paragraphs = RuleParagraphs::parse($rule->markdown);
        $found = $paragraphs->find($m[2]);
        if (null === $found) {
            return null;
        }
        [$ancestors, $paragraph] = $found;

        $breadcrumb = array_map(static fn (Rule $ancestor): string => $ancestor->heading(), [...$this->book->ancestors($rule), $rule]);

        return new ReferenceText($key, $rule->label.$m[2], '', $breadcrumb, $paragraphs->leadIns($ancestors), RuleParagraphs::blocksOf($paragraph, 0), [], self::RCV);
    }

    /**
     * « Cas 2 »: the summary only, the short text at the top of the case.
     */
    private function case(int $number): ?ReferenceText
    {
        $case = $this->corpus->case($number);

        return null === $case ? null : new ReferenceText('cas-'.$number, $case->reference(), '', [], [], [[$case->summary, 0]], [], self::CASE_BOOK);
    }

    private function definition(string $key): ?ReferenceText
    {
        $definition = $this->book->definitions()[$key] ?? null;
        if (null === $definition) {
            return null;
        }

        return new ReferenceText($key, $definition->title, '', ['Définitions'], [], RuleParagraphs::parse($definition->markdown)->blocksOfAll(), [], self::RCV);
    }

    /**
     * A section of a referee document, « Manuel du juge F.4.8 »: its own text, then its sub-sections; a document
     * alone: its top sections.
     */
    private function document(string $key): ?ReferenceText
    {
        $sections = $this->documents->sections();
        foreach ($sections as $section) {
            if (self::anchor($section) !== $key) {
                continue;
            }
            // the heading is shown as the title
            $text = trim((string) preg_replace('/\A#{2,4} .+\n/', '', $section->markdown));
            $children = array_map(
                static fn (DocumentSection $child): array => ['key' => self::anchor($child), 'label' => trim($child->number.' '.$child->title)],
                $this->documents->children($section->reference),
            );

            return new ReferenceText($key, $section->reference, $section->title, [$section->documentTitle, ...$section->breadcrumb], [], '' === $text ? [] : [[$text, 0]], $children, $section->documentTitle.' · '.$section->standing());
        }

        foreach ($sections as $section) {
            if ($section->document === $key) {
                $children = array_values(array_map(
                    static fn (DocumentSection $child): array => ['key' => self::anchor($child), 'label' => trim($child->number.' '.$child->title)],
                    array_filter($sections, static fn (DocumentSection $s): bool => $s->document === $key && null === $s->parent),
                ));

                return new ReferenceText($key, $section->documentReference, $section->documentTitle, [], [], [], $children, $section->standing());
            }
        }

        return null;
    }

    /**
     * « Manuel du juge F.4.8 » → "manuel-du-juge-F.4.8": the longest document name it starts with, then a section of
     * that document by number or title; the name alone is the document.
     */
    private function documentKey(string $cited): ?string
    {
        $index = $this->index();
        $wanted = DocumentCorpus::normalize($cited);
        $names = array_keys($index['documents']);
        usort($names, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));
        foreach ($names as $name) {
            if ($wanted !== $name && !str_starts_with($wanted, $name.' ')) {
                continue;
            }
            $document = $index['documents'][$name];
            $rest = trim(substr($wanted, \strlen($name)));

            return '' === $rest ? $document : ($index['sections'][$document][$rest] ?? null);
        }

        return null;
    }

    private static function anchor(DocumentSection $section): string
    {
        return $section->document.'-'.$section->key;
    }

    // " (a) (1)" → "(a)(1)"
    private static function path(string $path): string
    {
        return strtolower((string) preg_replace('/\s+/', '', $path));
    }
}
