<?php
declare(strict_types=1);

namespace App\Domain\RaceDocument;

/**
 * One clause of a notice of race or sailing instructions template: "12.3", "preambule", "entete"….
 */
final readonly class TemplateClause
{
    /**
     * @param string      $key    anchor of the clause: "12.3", "entete", "pointage"
     * @param string      $number published number ("12.3"), empty for unnumbered sections (préambule, annexes)
     * @param string|null $parent key of the enclosing clause
     * @param string      $body   Markdown under the heading: published text, {{fields}}, options and organiser notes
     */
    public function __construct(
        public string $key,
        public int $level,
        public string $number,
        public string $title,
        public ?string $parent,
        public string $body,
    ) {
    }
}
