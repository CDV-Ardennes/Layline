<?php
declare(strict_types=1);

namespace App\Infrastructure\Reference;

/**
 * The text of one rule, split into its paragraphs: the sub-paragraphs « (a) », « (1) » have no anchor in the source
 * files. The callouts (« > [!cas] », « > [!animation] ») are not part of the text of the rule.
 */
final readonly class RuleParagraphs
{
    /**
     * @param list<string>    $lead       what comes before the first paragraph
     * @param list<Paragraph> $paragraphs
     * @param list<string>    $closing    sentences that close the rule after its paragraphs
     */
    private function __construct(
        public array $lead,
        public array $paragraphs,
        public array $closing,
    ) {
    }

    public static function parse(string $markdown): self
    {
        $lead = [];
        $closing = [];
        /** @var list<array{label: string, text: string, parent: int}> $items in reading order, parent -1 for the rule */
        $items = [];
        /** @var array<int, list<string>> $closings closing sentences, by paragraph */
        $closings = [];
        /** @var list<array{int, int}> $open the paragraphs opened, outermost first: index, level */
        $open = [];
        $closingTarget = -1; // where the unlabelled blocks after a paragraph go: its parent, -1 for the rule
        $lastLetter = null;

        foreach (self::blocks($markdown) as $block) {
            if (!preg_match('/^\(([a-z]|\d+|[ivx]+)\)/', $block, $m)) {
                if ([] === $items) {
                    $lead[] = $block;
                } elseif (-1 === $closingTarget) {
                    $closing[] = $block;
                } else {
                    $closings[$closingTarget][] = $block;
                }
                continue;
            }

            $level = self::level($m[1], $lastLetter, [] === $open ? 0 : max(array_column($open, 1)));
            if (1 === $level) {
                $lastLetter = $m[1];
            }
            // close the paragraphs at this level or deeper
            while ([] !== $open && $open[array_key_last($open)][1] >= $level) {
                array_pop($open);
            }
            $parent = [] === $open ? -1 : $open[array_key_last($open)][0];
            $items[] = ['label' => $m[1], 'text' => $block, 'parent' => $parent];
            $open[] = [array_key_last($items), $level];
            // a sentence after the last paragraph closes its parent: (a) for (a)(2), the rule for (d)
            $closingTarget = $parent;
        }

        return new self($lead, self::tree($items, $closings, -1, ''), $closing);
    }

    /**
     * A paragraph from its path, « (a)(1) », with the paragraphs it belongs to, outermost first.
     *
     * @return array{list<Paragraph>, Paragraph}|null
     */
    public function find(string $path): ?array
    {
        $ancestors = [];
        $paragraphs = $this->paragraphs;
        while (true) {
            $found = null;
            foreach ($paragraphs as $paragraph) {
                if ($paragraph->path === $path) {
                    return [$ancestors, $paragraph];
                }
                if (str_starts_with($path, $paragraph->path)) {
                    $found = $paragraph;
                }
            }
            if (null === $found) {
                return null;
            }
            $ancestors[] = $found;
            $paragraphs = $found->children;
        }
    }

    /**
     * @return list<string> the path of every paragraph, in reading order
     */
    public function paths(): array
    {
        $paths = [];
        $walk = static function (array $paragraphs) use (&$walk, &$paths): void {
            foreach ($paragraphs as $paragraph) {
                $paths[] = $paragraph->path;
                $walk($paragraph->children);
            }
        };
        $walk($this->paragraphs);

        return $paths;
    }

    /**
     * The whole text, without the callouts.
     *
     * @return list<array{string, int}> Markdown block, depth
     */
    public function blocksOfAll(): array
    {
        $blocks = array_map(static fn (string $text): array => [$text, 0], $this->lead);
        foreach ($this->paragraphs as $paragraph) {
            array_push($blocks, ...self::blocksOf($paragraph, 0));
        }
        foreach ($this->closing as $text) {
            $blocks[] = [$text, 0];
        }

        return $blocks;
    }

    /**
     * A paragraph with its sub-paragraphs and its closing sentences.
     *
     * @return list<array{string, int}> Markdown block, depth
     */
    public static function blocksOf(Paragraph $paragraph, int $depth): array
    {
        $blocks = [[$paragraph->text, $depth]];
        foreach ($paragraph->children as $child) {
            array_push($blocks, ...self::blocksOf($child, $depth + 1));
        }
        foreach ($paragraph->closing as $text) {
            $blocks[] = [$text, $depth];
        }

        return $blocks;
    }

    /**
     * What a paragraph needs to be read: the lead-in of its parent when the paragraph completes it, and so on up to
     * the rule. « (1) » of 18.2(a) needs « (a) Quand le premier de deux bateaux atteint la *zone,* ».
     *
     * @param list<Paragraph> $ancestors outermost first
     *
     * @return list<string> outermost first
     */
    public function leadIns(array $ancestors): array
    {
        $contexts = array_map(static fn (Paragraph $paragraph): string => $paragraph->text, $ancestors);
        if ([] !== $this->lead) {
            array_unshift($contexts, $this->lead[array_key_last($this->lead)]);
        }

        $leadIns = [];
        foreach (array_reverse($contexts) as $context) {
            if (self::endsSentence($context)) {
                break;
            }
            array_unshift($leadIns, $context);
        }

        return $leadIns;
    }

    /**
     * « … atteint la *zone,* », « Cependant, si », « … comprend l’accord » are lead-ins; « … la règle 44.2. » is not.
     */
    public static function endsSentence(string $markdown): bool
    {
        $text = rtrim(str_replace(['*', '_'], '', $markdown));

        return 1 === preg_match('/[.;!?…»"”]$/u', $text);
    }

    /**
     * @return list<string>
     */
    private static function blocks(string $markdown): array
    {
        $blocks = [];
        foreach (preg_split('/\n[ \t]*\n/', trim($markdown)) ?: [] as $block) {
            $block = trim($block);
            // callouts: cases and animations of the rule, not its text
            if ('' === $block || str_starts_with($block, '> [!')) {
                continue;
            }
            $blocks[] = $block;
        }

        return $blocks;
    }

    /**
     * (a) is a paragraph, (1) a sub-paragraph, (i) a sub-sub-paragraph, unless it follows (h).
     */
    private static function level(string $label, ?string $lastLetter, int $deepest): int
    {
        if (ctype_digit($label)) {
            return 2;
        }
        $roman = 1 === preg_match('/^[ivx]+$/', $label);
        $nextLetter = 1 === \strlen($label) && null !== $lastLetter && \ord($label) === \ord($lastLetter) + 1;
        if ($roman && $deepest >= 2 && !$nextLetter) {
            return 3;
        }

        return 1;
    }

    /**
     * @param list<array{label: string, text: string, parent: int}> $items
     * @param array<int, list<string>>                              $closings
     *
     * @return list<Paragraph>
     */
    private static function tree(array $items, array $closings, int $parent, string $parentPath): array
    {
        $paragraphs = [];
        foreach ($items as $index => $item) {
            if ($item['parent'] === $parent) {
                $path = $parentPath.'('.$item['label'].')';
                $paragraphs[] = new Paragraph($path, $item['text'], self::tree($items, $closings, $index, $path), $closings[$index] ?? []);
            }
        }

        return $paragraphs;
    }
}
