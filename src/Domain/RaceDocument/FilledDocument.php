<?php
declare(strict_types=1);

namespace App\Domain\RaceDocument;

/**
 * A notice of race or sailing instructions generated from a template, with what is left to the organiser.
 */
final readonly class FilledDocument
{
    /**
     * @param string              $markdown  publishable document, without organiser notes
     * @param list<TemplateField> $missing   fields left as "[À COMPLÉTER : …]"
     * @param list<string>        $undecided clauses whose options were all kept, marked "[À CHOISIR]"
     * @param list<string>        $unknown   field, option or clause ids given that the template does not have
     * @param string|null         $event     name of the event, first field of the header
     */
    public function __construct(
        public string $markdown,
        public array $missing,
        public array $undecided,
        public array $unknown,
        public ?string $event = null,
    ) {
    }
}
