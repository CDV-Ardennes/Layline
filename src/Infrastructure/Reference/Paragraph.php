<?php
declare(strict_types=1);

namespace App\Infrastructure\Reference;

/**
 * A lettered or numbered paragraph of a rule: « (a) Quand le premier de deux bateaux atteint la *zone,* ».
 */
final readonly class Paragraph
{
    /**
     * @param string          $path     labels from the rule down to this paragraph: "(a)(1)"
     * @param string          $text     the paragraph itself, label included, as Markdown
     * @param list<Paragraph> $children
     * @param list<string>    $closing  sentences that close the paragraph after its sub-paragraphs
     */
    public function __construct(
        public string $path,
        public string $text,
        public array $children = [],
        public array $closing = [],
    ) {
    }

    /**
     * Whether the paragraph ends a sentence, so that its sub-paragraphs can be read without it:
     * « (a) Quand le premier de deux bateaux atteint la *zone,* » does not.
     */
    public function endsSentence(): bool
    {
        return RuleParagraphs::endsSentence($this->text);
    }
}
