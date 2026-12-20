<?php
declare(strict_types=1);

namespace App\Infrastructure\Reference;

/**
 * A rule of the RCV or of an appendix, as numbered in the book: « 18 », « 18.2 », « C2.3 », an appendix itself, or an
 * RCV rule restated by an appendix (« B 44.2 »).
 */
final readonly class Rule
{
    /**
     * @param string       $key      key of the reference: "rcv-18.2", "rcv-C2.3", "rcv-B-44.2", "rcv-annexe-p"
     * @param string       $number   "18.2", "C2.3", "44.2", "P"
     * @param string       $label    citation: "RCV 18.2", "Annexe C2.3", "Annexe B 44.2", "Annexe P"
     * @param string       $title    "Donner la place à la marque", empty for a sub-rule numbered in bold without one
     * @param list<string> $children keys of the sub-rules, in book order
     * @param string       $markdown own text, without its sub-rules
     */
    public function __construct(
        public string $key,
        public string $number,
        public string $label,
        public string $title,
        public ?string $parent,
        public array $children,
        public string $markdown,
    ) {
    }

    public function isAppendix(): bool
    {
        return str_starts_with($this->key, 'rcv-annexe-');
    }

    public function withChildren(string ...$children): self
    {
        return new self($this->key, $this->number, $this->label, $this->title, $this->parent, array_values($children), $this->markdown);
    }

    /**
     * « 18.2 Donner la place à la marque », for a breadcrumb or a list of sub-rules.
     */
    public function heading(): string
    {
        if ($this->isAppendix()) {
            return $this->label.' – '.$this->title; // « Annexe P – Procédures spéciales pour la règle 42 »
        }
        if ('' !== $this->title) {
            return $this->number.' '.$this->title;
        }

        // no title: the beginning of the text
        $text = trim((string) preg_replace('/\s+/', ' ', str_replace(['*', '_'], '', $this->markdown)));

        return $this->number.' '.(mb_strlen($text) > 70 ? rtrim(mb_substr($text, 0, 69)).'…' : $text);
    }
}
