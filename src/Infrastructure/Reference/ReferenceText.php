<?php
declare(strict_types=1);

namespace App\Infrastructure\Reference;

/**
 * The cited part of a reference, as its popover shows it: never the whole text around it.
 */
final readonly class ReferenceText
{
    /**
     * @param string                                  $label      citation: "RCV 18.2(a)(1)", "Cas 2", "Manuel du juge F.4.8", "Zone"
     * @param list<string>                            $breadcrumb headings above it: "18 Place à la marque", "18.2 Donner la place à la marque"
     * @param list<string>                            $leadIns    Markdown of the lead-ins the cited paragraph completes
     * @param list<array{string, int}>                $blocks     Markdown of the cited text, by block, with its depth
     * @param list<array{key: string, label: string}> $children   sub-rules or sub-sections, each opening its own text
     * @param string                                  $source     the book or document it comes from
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $title,
        public array $breadcrumb,
        public array $leadIns,
        public array $blocks,
        public array $children,
        public string $source,
    ) {
    }
}
