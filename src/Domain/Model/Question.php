<?php
declare(strict_types=1);

namespace App\Domain\Model;

/**
 * A question of a question card: the information the assistant needs, asked as a choice or as free text.
 *
 * @phpstan-type QuestionData array{label: string, hint: string|null, kind: string, choices: list<string>, default: string|null}
 */
final readonly class Question
{
    /** the answer offered by every question, sent as is */
    public const string DONT_KNOW = 'Je ne sais pas';

    /** @var list<string> */
    public array $choices;

    /**
     * @param list<string> $choices the answers offered by a choice question
     * @param string|null  $default the usual value, one of the choices: it is offered first, not pre-selected
     */
    public function __construct(
        public string $label,
        public ?string $hint,
        public QuestionKind $kind,
        array $choices = [],
        public ?string $default = null,
    ) {
        // the usual value comes first
        if (null !== $default && \in_array($default, $choices, true)) {
            $choices = [$default, ...array_values(array_filter($choices, static fn (string $c): bool => $c !== $default))];
        }
        $this->choices = $choices;
    }

    /**
     * "Bord du bateau jaune (un choix : tribord ; bâbord)", as the assistant's message keeps it for the model.
     */
    public function asText(): string
    {
        $text = $this->label;
        if (null !== $this->hint && '' !== $this->hint) {
            $text .= ' — '.$this->hint;
        }
        if ($this->kind->hasChoices()) {
            $choices = array_map(fn (string $c): string => $c === $this->default ? $c.' (par défaut)' : $c, $this->choices);
            $text .= \sprintf(' (%s : %s)', QuestionKind::Single === $this->kind ? 'un choix' : 'plusieurs choix', implode(' ; ', $choices));
        }

        return $text;
    }

    /**
     * @return QuestionData
     */
    public function toArray(): array
    {
        return [
            'label' => $this->label,
            'hint' => $this->hint,
            'kind' => $this->kind->value,
            'choices' => $this->choices,
            'default' => $this->default,
        ];
    }

    /**
     * @param QuestionData $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['label'], $data['hint'], QuestionKind::from($data['kind']), $data['choices'], $data['default']);
    }
}
