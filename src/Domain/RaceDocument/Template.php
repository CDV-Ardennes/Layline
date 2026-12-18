<?php
declare(strict_types=1);

namespace App\Domain\RaceDocument;

/**
 * A FFVoile notice of race (AC) or sailing instructions (IC) template, in the Markdown of data/divers/md:
 * - `{{label}}` or `{{a | b}}`: value to fill in, identified by clause and rank ("12.3#1");
 * - paragraphs starting with `**Option 2** :` or `**4.2.1 Option grade 5** :`: alternatives, one to keep;
 * - `> [!note-organisateur]` callouts: instructions to the organiser, never published;
 * - clause "entete": title and header of the document.
 *
 * @phpstan-type Block array{kind: 'note'|'marker'|'text', text: string}|array{kind: 'option', text: string, group: string, option: string, prefix: string|null}
 */
final class Template
{
    /** "**Option 2** :", "**4.2.1 Option grade 5** :", "**27.1 Option 1** :" */
    private const string OPTION = '/^\*\*(?:(\S+) )?Option ([^*]+?)\*\*\s*:?\s*/u';
    private const string FIELD = '/\{\{(.+?)}}/u';
    public const string HEADER = 'entete';

    /** @var array<string, list<Block>> clause key => blocks */
    private array $blocks = [];

    /**
     * @param list<TemplateClause> $clauses in document order
     */
    public function __construct(
        public readonly string $document,
        public readonly string $reference,
        public readonly string $title,
        public readonly array $clauses,
    ) {
        foreach ($clauses as $clause) {
            $this->blocks[$clause->key] = self::blocks($clause);
        }
    }

    /**
     * « Avis de course » or « Instructions de course », as the header of its PDF names it.
     */
    public function type(): string
    {
        return str_starts_with($this->document, 'ac-') ? 'Avis de course' : 'Instructions de course';
    }

    /**
     * The first field with this label, in document order: « description des parcours ».
     */
    public function field(string $label): ?TemplateField
    {
        foreach ($this->clauses as $clause) {
            foreach ($this->fields($clause) as $field) {
                if (0 === strcasecmp($field->label, $label)) {
                    return $field;
                }
            }
        }

        return null;
    }

    /**
     * @return list<TemplateField> fields of a clause, published text only (not notes)
     */
    public function fields(TemplateClause $clause): array
    {
        $fields = [];
        foreach ($this->blocks[$clause->key] as $block) {
            if ('note' === $block['kind']) {
                continue;
            }
            foreach (explode("\n", $block['text']) as $line) {
                preg_match_all(self::FIELD, $line, $matches);
                foreach ($matches[1] as $label) {
                    $choices = str_contains($label, '|') ? array_map('trim', explode('|', $label)) : [];
                    $fields[] = new TemplateField($clause->key.'#'.(\count($fields) + 1), trim($label), $choices, self::excerpt($line, 220));
                }
            }
        }

        return $fields;
    }

    /**
     * @return list<TemplateOption>
     */
    public function options(TemplateClause $clause): array
    {
        $options = [];
        $current = null;
        foreach ($this->blocks[$clause->key] as $block) {
            if ('option' === $block['kind']) {
                $current = \count($options);
                $options[] = ['id' => $clause->key.'/'.$block['option'], 'group' => $block['group'], 'label' => $block['option'], 'text' => (string) preg_replace(self::OPTION, '', $block['text'])];
            } elseif ('text' === $block['kind'] && null !== $current) {
                $options[$current]['text'] .= ' '.$block['text'];
            } else {
                $current = null;
            }
        }

        return array_map(static fn (array $o): TemplateOption => new TemplateOption($o['id'], $o['group'], $o['label'], self::excerpt($o['text'], 160)), $options);
    }

    /**
     * @return list<string> organiser notes of a clause, one per callout
     */
    public function notes(TemplateClause $clause): array
    {
        $notes = [];
        foreach ($this->blocks[$clause->key] as $block) {
            if ('note' === $block['kind']) {
                $text = trim((string) preg_replace(['/^>\s?/m', '/\[!note-organisateur\]\s*/'], '', $block['text']));
                if ('' !== $text) {
                    $notes[] = (string) preg_replace('/\s*\n\s*/', ' ', $text);
                }
            }
        }

        return $notes;
    }

    /**
     * The publishable document: fields replaced, chosen options kept, notes and omitted clauses removed.
     * Nothing blocks: a missing value becomes "[À COMPLÉTER : label]", options left undecided are all kept under "[À CHOISIR]".
     *
     * @param array<string, string> $values  field id => value ("12.3#1" => "4 minutes")
     * @param list<string>          $options option ids to keep ("14.3/2")
     * @param list<string>          $omitted clause keys to remove with their sub-clauses ("9.3", "plantes")
     */
    public function fill(array $values, array $options = [], array $omitted = []): FilledDocument
    {
        $fieldIds = $optionIds = $keys = [];
        foreach ($this->clauses as $clause) {
            $keys[self::id($clause->key)] = $clause->key;
            foreach ($this->fields($clause) as $field) {
                $fieldIds[self::id($field->id)] = $field->id;
            }
            foreach ($this->options($clause) as $option) {
                $optionIds[self::id($option->id)] = $option;
            }
        }

        $unknown = [];
        $filled = [];
        foreach ($values as $id => $value) {
            $field = $fieldIds[self::id($id)] ?? null;
            if (null === $field) {
                $unknown[] = $id;
            } else {
                $filled[$field] = $value;
            }
        }
        $chosen = []; // group => label
        foreach ($options as $id) {
            $option = $optionIds[self::id($id)] ?? null;
            if (null === $option) {
                $unknown[] = $id;
            } else {
                $chosen[$option->group] = $option->label;
            }
        }
        $removed = [];
        foreach ($omitted as $id) {
            $key = $keys[self::id($id)] ?? null;
            if (null === $key) {
                $unknown[] = $id;
            } else {
                $removed[$key] = true;
            }
        }

        $out = $missing = $undecided = [];
        foreach ($this->clauses as $clause) {
            if (isset($removed[$clause->key]) || (null !== $clause->parent && isset($removed[$clause->parent]))) {
                $removed[$clause->key] = true;
                continue;
            }
            $fields = $this->fields($clause);
            $rank = 0;
            $blocks = [];
            $keep = true; // inside an option: is it kept?
            $marked = [];
            foreach ($this->blocks[$clause->key] as $block) {
                if ('note' === $block['kind']) {
                    $keep = true; // a note ends an option

                    continue;
                }
                $count = (int) preg_match_all(self::FIELD, $block['text']);
                $text = $block['text'];
                if ('option' === $block['kind']) {
                    $choice = $chosen[$block['group']] ?? null;
                    if (null === $choice) {
                        $keep = true;
                        if (!isset($marked[$block['group']])) {
                            $marked[$block['group']] = true;
                            $undecided[] = $clause->key;
                            $blocks[] = '**[À CHOISIR : garder une seule des options ci-dessous]**';
                        }
                    } else {
                        $keep = $choice === $block['option'];
                        // the marker goes, the sub-clause number stays: "**4.2.1** (a) …"
                        $text = rtrim((string) preg_replace(self::OPTION, null === $block['prefix'] ? '' : '**'.$block['prefix'].'** ', $text), ' ');
                    }
                } elseif ('marker' === $block['kind']) {
                    $keep = true;
                }
                if (!$keep) {
                    $rank += $count;
                    continue;
                }
                $text = (string) preg_replace_callback(self::FIELD, static function () use (&$rank, $fields, $filled, &$missing): string {
                    $field = $fields[$rank++];
                    if (isset($filled[$field->id]) && '' !== trim($filled[$field->id])) {
                        return trim($filled[$field->id]);
                    }
                    $missing[] = $field;

                    return '**[À COMPLÉTER : '.$field->label.']**';
                }, $text);
                if ('' !== trim($text)) {
                    $blocks[] = $text;
                }
            }
            $out[] = self::section($clause, $blocks);
        }

        return new FilledDocument(
            trim(implode("\n\n", array_filter($out, static fn (string $s): bool => '' !== $s)))."\n",
            $missing,
            array_values(array_unique($undecided)),
            $unknown,
            // the first field of the header names the event: {{Nom de la compétition}}
            isset($filled[self::HEADER.'#1']) && '' !== trim($filled[self::HEADER.'#1']) ? trim($filled[self::HEADER.'#1']) : null,
        );
    }

    /**
     * Published layout: the header becomes the title, clauses N get a heading, clauses N.M start with their number in bold
     * like the FFVoile documents ("**12.3** Un bateau qui…").
     *
     * @param list<string> $blocks
     */
    private static function section(TemplateClause $clause, array $blocks): string
    {
        if (self::HEADER === $clause->key) {
            $title = array_shift($blocks);

            return implode("\n\n", [...(null === $title ? [] : ['# '.$title]), ...$blocks]);
        }
        if ('' === $clause->number || $clause->level <= 2) {
            $heading = str_repeat('#', $clause->level).' '.('' === $clause->number ? $clause->title : $clause->number.' '.$clause->title);

            return implode("\n\n", [$heading, ...$blocks]);
        }
        if ([] === $blocks) {
            return '';
        }
        $number = '**'.$clause->number.'**';
        // a list, a table or a bold marker cannot follow the number on the same line
        preg_match('/^(?:[-|*>]|\d+\.\s)/', $blocks[0]) ? array_unshift($blocks, $number) : $blocks[0] = $number.' '.$blocks[0];

        return implode("\n\n", $blocks);
    }

    /**
     * @return list<Block>
     */
    private static function blocks(TemplateClause $clause): array
    {
        $blocks = [];
        foreach (preg_split('/\n[ \t]*\n/', trim($clause->body)) ?: [] as $text) {
            $text = trim($text, "\n");
            if ('' === trim($text)) {
                continue;
            }
            if (str_starts_with($text, '>')) {
                $blocks[] = ['kind' => 'note', 'text' => $text];
            } elseif (preg_match(self::OPTION, $text, $m)) {
                $prefix = '' === $m[1] ? null : $m[1];
                $blocks[] = ['kind' => 'option', 'text' => $text, 'group' => trim($clause->key.' '.$prefix), 'option' => trim($m[2]), 'prefix' => $prefix];
            } elseif (str_starts_with($text, '**')) {
                $blocks[] = ['kind' => 'marker', 'text' => $text];
            } else {
                $blocks[] = ['kind' => 'text', 'text' => $text];
            }
        }

        return $blocks;
    }

    /**
     * Ids as the model may write them: "IC 14.3 / Option 2", "§9.3", "Entete #1".
     */
    private static function id(string $id): string
    {
        $id = mb_strtolower(trim($id));
        $id = (string) preg_replace(['/^§/u', '/\s*([#\/])\s*/u', '/\/option\s+/u', '/\s+/u'], ['', '$1', '/', ' '], $id);

        return str_replace(['é', 'è', 'ê'], 'e', $id);
    }

    private static function excerpt(string $text, int $length): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1).'…' : $text;
    }
}
