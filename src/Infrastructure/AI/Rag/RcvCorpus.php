<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Rag;

use App\Infrastructure\Media\MediaUrls;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads the retrievable part of the rules: the case book and the RCV appendices (Markdown files).
 */
final class RcvCorpus
{
    /** directories the image paths of the files are relative to, from data/ (keys of the media storage) */
    private const string CASES_MEDIA = 'livre-des-cas-ws-2025-2028/cas';
    private const string RULES_MEDIA = 'rcv-2025-2028';

    /** @var array<int, CaseDocument>|null */
    private ?array $cases = null;
    /** @var list<AnnexSection>|null */
    private ?array $sections = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/data/livre-des-cas-ws-2025-2028/cas')]
        private readonly string $casesDirectory,
        #[Autowire('%kernel.project_dir%/data/rcv-2025-2028/md')]
        private readonly string $rulesDirectory,
        private readonly MediaUrls $media,
    ) {
    }

    /**
     * @return array<int, CaseDocument> indexed by case number
     */
    public function cases(): array
    {
        if (null !== $this->cases) {
            return $this->cases;
        }

        $this->cases = [];
        foreach (glob($this->casesDirectory.'/cas-*.md') ?: [] as $file) {
            [$frontMatter, $body] = self::split((string) file_get_contents($file));
            if (!preg_match('/^cas: (\d+)$/m', $frontMatter, $number)) {
                continue;
            }
            preg_match_all('/^  - "(.+)"$/m', $frontMatter, $rules);
            preg_match('/^> (.+)$/m', $body, $summary);
            // images stay, as URLs of the media route (case diagrams)
            $markdown = trim($this->media->resolve($body, self::CASES_MEDIA));

            $this->cases[(int) $number[1]] = new CaseDocument((int) $number[1], $rules[1], $summary[1] ?? '', $markdown, basename($file));
        }
        ksort($this->cases);

        return $this->cases;
    }

    public function case(int $number): ?CaseDocument
    {
        return $this->cases()[$number] ?? null;
    }

    /**
     * Appendices split per rule: one section per heading carrying an anchor.
     *
     * @return list<AnnexSection>
     */
    public function annexSections(): array
    {
        if (null !== $this->sections) {
            return $this->sections;
        }

        $this->sections = [];
        foreach (glob($this->rulesDirectory.'/annexe-*.md') ?: [] as $file) {
            [, $body] = self::split((string) file_get_contents($file));
            preg_match('/^# (.+?) \{#rcv-annexe-([a-z])\}$/m', $body, $title);
            if (!$title) {
                continue;
            }
            $annex = strtoupper($title[2]);
            $parts = preg_split('/^(?=#{2,4} .+ \{#[^}]+\}$)/m', $body) ?: [];
            foreach ($parts as $part) {
                if (!preg_match('/^#{2,4} (.+) \{#([^}]+)\}$/m', $part, $heading)) {
                    continue;
                }
                $markdown = trim($this->media->resolve($part, self::RULES_MEDIA));
                $this->sections[] = new AnnexSection($annex, $title[1], $heading[1], $heading[2], $markdown, basename($file));
            }
        }

        return $this->sections;
    }

    /**
     * A rule of an appendix: its own rules ("C2", "C2.3", "B4.1(a)") or an RCV rule it restates
     * ("B 44.2", or "B44.2" when the appendix has no rule B44.2). Numbered sub-rules without their own
     * heading are cut out of their parent section.
     */
    public function annexRule(string $reference): ?AnnexSection
    {
        $reference = strtoupper((string) preg_replace('/^(annexe|r[eè]gle)\s*/i', '', trim($reference)));
        $reference = (string) preg_replace('/\(.*$/', '', $reference); // C2.3(a) -> C2.3
        if (!preg_match('/^([A-Z])\s*(\d+(?:\.\d+)*)$/', $reference, $parts)) {
            return null; // a bare "18" is a core rule, not an appendix one
        }

        return $this->findAnnexRule($parts[1].$parts[2]) ?? $this->findAnnexRule($parts[1].' '.$parts[2]);
    }

    private function findAnnexRule(string $reference): ?AnnexSection
    {
        $sections = $this->annexSections();

        foreach ($sections as $section) {
            if ($section->reference() === $reference) {
                return $section;
            }
        }

        // sub-rule written as a bold paragraph inside its parent section: "**C2.3** …"
        $parent = $reference;
        while (str_contains($parent, '.')) {
            $parent = substr($parent, 0, (int) strrpos($parent, '.'));
            foreach ($sections as $section) {
                if ($section->reference() !== $parent) {
                    continue;
                }
                // restated RCV rules are numbered without the appendix letter: "B 44.2" -> "**44.2**"
                $number = (string) preg_replace('/^[A-Z] /', '', $reference);
                if (preg_match('/^\*\*'.preg_quote($number, '/').'\*\*.*?(?=^\*\*[A-Z]?\d+(?:\.\d+)*\*\*|^#|\z)/ms', $section->markdown, $match)) {
                    return new AnnexSection($section->annex, $section->annexTitle, $reference, $section->anchor, trim($match[0]), $section->source);
                }
            }
        }

        return null;
    }

    /**
     * An RCV rule as restated by an appendix, with all its parts: "B 44.2" -> B 44, B 44.1 and B 44.2,
     * so that a sub-rule is never read without the rest of the modified rule.
     */
    public function restatedRule(AnnexSection $section): ?string
    {
        if (!preg_match('/^rcv-(\d+)(?:\.\d+)*$/', $section->anchor, $rule)) {
            return null;
        }

        $parts = array_filter(
            $this->annexSections(),
            static fn (AnnexSection $other): bool => $other->annex === $section->annex
                && 1 === preg_match('/^rcv-'.$rule[1].'(?:\.\d+)*$/', $other->anchor),
        );

        return implode("\n\n", array_map(static fn (AnnexSection $part): string => $part->markdown, $parts));
    }

    /**
     * @return list<string> references of the rules of an appendix ("C" -> ["C1", "C2", …])
     */
    public function annexReferences(string $annex): array
    {
        $annex = strtoupper(trim((string) preg_replace('/^annexe\s*/i', '', trim($annex))))[0] ?? '';

        return array_values(array_map(
            static fn (AnnexSection $section): string => $section->reference(),
            array_filter($this->annexSections(), static fn (AnnexSection $section): bool => $section->annex === $annex),
        ));
    }

    /**
     * @return array{string, string} front matter, body
     */
    private static function split(string $markdown): array
    {
        if (preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $markdown, $m)) {
            return [$m[1], $m[2]];
        }

        return ['', $markdown];
    }
}
