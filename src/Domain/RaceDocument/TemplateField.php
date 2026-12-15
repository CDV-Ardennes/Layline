<?php
declare(strict_types=1);

namespace App\Domain\RaceDocument;

/**
 * A value the organiser fills in: {{Nom de la compétition}}, {{temps sur temps | temps sur distance}}….
 */
final readonly class TemplateField
{
    /**
     * @param string       $id      clause key and rank in the clause: "12.3#1"
     * @param list<string> $choices allowed values when the field is a choice ({{a | b}})
     * @param string       $context line of the template holding the field
     */
    public function __construct(
        public string $id,
        public string $label,
        public array $choices,
        public string $context,
    ) {
    }
}
