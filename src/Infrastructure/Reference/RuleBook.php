<?php
declare(strict_types=1);

namespace App\Infrastructure\Reference;

use App\Infrastructure\Media\MediaUrls;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The rules of the RCV and of its appendices, and the definitions, read from the Markdown files of the book.
 *
 * A rule is a heading carrying an anchor ("### 18. Place à la marque {#rcv-18}") or a number in bold at the start of
 * a paragraph ("**18.4** **Empanner dans la zone**", "**C2.3** Ajouter à la définition…"). Anchors are unique per
 * file only: the core rule 11 and the sailing instruction 11 of Appendix S share "rcv-11", so the rules of an appendix
 * carry its letter.
 */
final class RuleBook
{
    /** directory the image paths of the files are relative to, from data/ (keys of the media storage) */
    private const string MEDIA = 'rcv-2025-2028';

    private const string NUMBER = '[A-Z]?\d+(?:\.\d+)*';

    /** @var array<string, Rule>|null */
    private ?array $rules = null;
    /** @var array<string, Definition> */
    private array $definitions = [];

    public function __construct(
        #[Autowire('%kernel.project_dir%/data/rcv-2025-2028/md')]
        private readonly string $directory,
        private readonly MediaUrls $media,
    ) {
    }

    /**
     * @return array<string, Rule> by key, in book order
     */
    public function rules(): array
    {
        if (null === $this->rules) {
            $this->load();
        }

        return $this->rules ?? [];
    }

    public function rule(string $key): ?Rule
    {
        return $this->rules()[$key] ?? null;
    }

    /**
     * @return list<Rule> the rules a rule belongs to, outermost first
     */
    public function ancestors(Rule $rule): array
    {
        $ancestors = [];
        while (null !== $rule->parent && null !== ($rule = $this->rule($rule->parent))) {
            array_unshift($ancestors, $rule);
        }

        return $ancestors;
    }

    /**
     * @return array<string, Definition> by key, in book order
     */
    public function definitions(): array
    {
        $this->rules();

        return $this->definitions;
    }

    /**
     * @return list<string> files read, for the cache key of what is built from them
     */
    public function files(): array
    {
        $files = glob($this->directory.'/*.md') ?: [];
        sort($files, \SORT_NATURAL);

        return $files;
    }

    private function load(): void
    {
        $rules = [];
        $this->definitions = [];
        foreach ($this->files() as $file) {
            $body = (string) preg_replace('/\A---\n.*?\n---\n/s', '', (string) file_get_contents($file));
            $appendix = preg_match('/^# .+ \{#rcv-annexe-([a-z])\}$/m', $body, $m) ? strtoupper($m[1]) : null;

            $open = []; // heading level => key of the rule it opens, null for a chapter, a section…
            foreach (preg_split('/^(?=#{1,4} .+ \{#[^}]+\}$)/m', $body) ?: [] as $part) {
                if (!preg_match('/\A(#{1,4}) (.+) \{#([^}]+)\}$/m', $part, $heading)) {
                    continue; // text before the first heading
                }
                $level = \strlen($heading[1]);
                $content = trim($this->media->resolve(substr($part, \strlen($heading[0])), self::MEDIA));
                $open = array_filter($open, static fn (int $openLevel): bool => $openLevel < $level, \ARRAY_FILTER_USE_KEY);

                if (null === $appendix && str_starts_with($heading[3], 'def-')) {
                    $this->definitions[$heading[3]] = new Definition($heading[3], $heading[2], $content);
                    continue;
                }

                $openRules = array_filter($open);
                $parent = [] === $openRules ? null : (string) end($openRules);
                $rule = self::headingRule($heading[3], $heading[2], $appendix, $parent);
                $open[$level] = $rule?->key;
                if (null === $rule || isset($rules[$rule->key])) {
                    continue;
                }

                // the sub-rules numbered in bold are cut out of the text of the heading
                $chunks = preg_split('/^(?=\*\*'.self::NUMBER.'\*\*)/m', $content) ?: [$content];
                $rules[$rule->key] = new Rule($rule->key, $rule->number, $rule->label, $rule->title, $rule->parent, [], trim(array_shift($chunks)));
                foreach ($chunks as $chunk) {
                    if (!preg_match('/\A\*\*('.self::NUMBER.')\*\*[ \t]*(?:\*\*([^*\n]+)\*\*[ \t]*(?:\n|\z))?/', $chunk, $bold)) {
                        continue;
                    }
                    $number = $bold[1];
                    [$key, $label] = self::citation($number, $appendix);
                    if (isset($rules[$key])) {
                        continue;
                    }
                    $rules[$key] = new Rule($key, $number, $label, trim($bold[2] ?? ''), self::boldParent($rules, $rule->key, $number), [], trim(substr($chunk, \strlen($bold[0]))));
                }
            }
        }

        // children in book order
        $children = [];
        foreach ($rules as $rule) {
            if (null !== $rule->parent) {
                $children[$rule->parent][] = $rule->key;
            }
        }
        foreach ($children as $parent => $keys) {
            if (isset($rules[$parent])) {
                $rules[$parent] = $rules[$parent]->withChildren(...$keys);
            }
        }

        $this->rules = $rules;
    }

    /**
     * The rule a heading opens: "18. Place à la marque {#rcv-18}", "P2.1 Première pénalité {#rcv-P2.1}",
     * "Annexe P – Procédures spéciales pour la règle 42 {#rcv-annexe-p}"; null for a chapter, a section, a signal….
     */
    private static function headingRule(string $anchor, string $text, ?string $appendix, ?string $parent): ?Rule
    {
        if (preg_match('/^rcv-annexe-([a-z])$/', $anchor, $m)) {
            $letter = strtoupper($m[1]);
            $title = (string) preg_replace('/^Annexe [A-Z]\s*[–-]\s*/u', '', $text);

            return new Rule($anchor, $letter, 'Annexe '.$letter, $title, null, [], '');
        }
        if (!preg_match('/^rcv-('.self::NUMBER.')$/', $anchor, $m)) {
            return null;
        }
        $number = $m[1];
        [$key, $label] = self::citation($number, $appendix);
        $title = preg_match('/^'.preg_quote($number, '/').'\.?\s+(.+)$/u', $text, $t) ? $t[1] : $text;

        return new Rule($key, $number, $label, $title, $parent, [], '');
    }

    /**
     * @return array{string, string} key and citation of a rule number: "18.2" of the RCV, "C2.3" of Appendix C,
     *                               "44.2" restated by Appendix B
     */
    private static function citation(string $number, ?string $appendix): array
    {
        return match (true) {
            null === $appendix => ['rcv-'.$number, 'RCV '.$number],
            ctype_alpha($number[0]) => ['rcv-'.$number, 'Annexe '.$number],
            default => ['rcv-'.$appendix.'-'.$number, 'Annexe '.$appendix.' '.$number],
        };
    }

    /**
     * The rule a bold number belongs to: "**C2.3**" in C2, but "**18.4**" written after the heading of 18.3 is a
     * sub-rule of 18.
     *
     * @param array<string, Rule> $rules
     */
    private static function boldParent(array $rules, string $heading, string $number): string
    {
        $parentNumber = str_contains($number, '.') ? substr($number, 0, (int) strrpos($number, '.')) : null;
        for ($key = $heading; null !== $key && isset($rules[$key]); $key = $rules[$key]->parent) {
            if ($rules[$key]->number === $parentNumber) {
                return $key;
            }
        }

        return $heading;
    }
}
