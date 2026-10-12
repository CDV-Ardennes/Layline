<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Rag;

/**
 * One case of the World Sailing case book, read from its Markdown file.
 */
final readonly class CaseDocument
{
    /**
     * @param list<string> $rules rule references the case interprets ("Règle 18.2(a)(2)", "Définitions")
     */
    public function __construct(
        public int $number,
        public array $rules,
        public string $summary,
        public string $markdown,
        public string $source,
    ) {
    }

    public function reference(): string
    {
        return 'Cas '.$this->number;
    }
}
