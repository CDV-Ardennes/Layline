<?php
declare(strict_types=1);

namespace App\Infrastructure\Reference;

use App\Domain\Service\ReferenceCheck;

/**
 * Finds the references of an answer as the page highlights them (assets/markdown.js): rules and appendices in the
 * text, cases, and the items of the closing « Sources : » line.
 */
final readonly class CitedReferences implements ReferenceCheck
{
    /** same patterns as RULE and CASE in assets/markdown.js */
    private const string RULE = '/\b(?:(?:[Rr]ègles?|RCV)\s+[A-Z]?\d{1,2}(?:\.\d+)*(?:\s*\([a-z0-9]+\))*|[Aa]nnexe\s+[A-Z](?![\p{L}\'’])(?:\d+(?:\.\d+)*)?(?:\s*\([a-z0-9]+\))*)/u';
    private const string CASE = '/\b[Cc]as\s+\d{1,3}\b/u';
    private const string SOURCES = '/^\s*Sources?\s*:\s*(.+)$/mi';

    public function __construct(private References $references)
    {
    }

    public function unknown(string $answer): array
    {
        // code is not cited text: the drafted notices of race and sailing instructions
        $text = (string) preg_replace(['/^(`{3,}|~{3,}).*?^\1/ms', '/`[^`\n]*`/'], '', $answer);

        $cited = [];
        preg_match_all(self::SOURCES, $text, $sources);
        $last = array_key_last($sources[1]);
        if (null !== $last) {
            foreach (preg_split('/\s*[;,]\s*/', $sources[1][$last]) ?: [] as $item) {
                $item = trim(rtrim(trim($item), '.'));
                if ('' !== $item && mb_strlen($item) <= 40) {
                    $cited[] = $item;
                }
            }
            $text = str_replace($sources[0][$last], '', $text);
        }
        preg_match_all(self::RULE, $text, $rules);
        preg_match_all(self::CASE, $text, $cases);
        array_push($cited, ...$rules[0], ...$cases[0]);

        $unknown = [];
        foreach ($cited as $reference) {
            $reference = trim((string) preg_replace('/\s+/u', ' ', $reference));
            if (null === $this->references->resolve($reference)) {
                $unknown[mb_strtolower($reference)] ??= $reference;
            }
        }

        return array_values($unknown);
    }
}
