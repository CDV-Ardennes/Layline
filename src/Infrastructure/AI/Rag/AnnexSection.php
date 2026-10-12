<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Rag;

/**
 * One rule (heading section) of an RCV appendix, read from its Markdown file.
 */
final readonly class AnnexSection
{
    public function __construct(
        public string $annex,
        public string $annexTitle,
        public string $title,
        public string $anchor,
        public string $markdown,
        public string $source,
    ) {
    }

    /**
     * "C2", "B4" for the appendix's own rules, "B 44.2" for an RCV rule restated by the appendix
     * (windsurf, kiteboard…), otherwise the section title.
     */
    public function reference(): string
    {
        return match (true) {
            1 === preg_match('/^rcv-([A-Z]\d+(?:\.\d+)*)$/', $this->anchor, $m) => $m[1],
            1 === preg_match('/^rcv-(\d+(?:\.\d+)*)$/', $this->anchor, $m) => $this->annex.' '.$m[1],
            default => $this->title,
        };
    }
}
