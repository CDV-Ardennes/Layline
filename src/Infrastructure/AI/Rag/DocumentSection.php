<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Rag;

/**
 * One section (heading carrying an anchor) of a referee document of data/divers: judges manual,
 * CCA directives, sailing instruction templates….
 */
final readonly class DocumentSection
{
    /**
     * @param string       $reference  citation of the section: "Manuel du juge F.4.8", "Directives CCA – Départ sous pavillon noir"
     * @param string       $number     citation number of the section ("F.4.8", "§32", "Annexe B"), empty when it has none
     * @param string|null  $parent     reference of the parent section, null at the top of the document
     * @param list<string> $breadcrumb headings of the parent sections, outermost first
     * @param list<string> $roles      jury, comite-course, comite-technique
     * @param string       $key        anchor of the heading without the document prefix: "F.4.8", "preambule"
     */
    public function __construct(
        public string $document,
        public string $documentReference,
        public string $documentTitle,
        public string $reference,
        public string $number,
        public string $title,
        public int $level,
        public ?string $parent,
        public array $breadcrumb,
        public string $markdown,
        public string $status,
        public array $roles,
        public string $date,
        public ?string $warning,
        public string $source,
        public string $key,
    ) {
    }

    /**
     * "Guide World Sailing, 2026-01", for the reader to weigh the text.
     */
    public function standing(): string
    {
        return \sprintf('%s, %s', DocumentCorpus::STATUSES[$this->status] ?? $this->status, $this->date);
    }
}
