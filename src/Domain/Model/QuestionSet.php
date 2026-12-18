<?php
declare(strict_types=1);

namespace App\Domain\Model;

/**
 * The questions of a question card, asked one at a time and answered in one message.
 *
 * @phpstan-import-type QuestionData from Question
 *
 * @phpstan-type QuestionSetData array{questions: list<QuestionData>, canGenerate: bool}
 */
final readonly class QuestionSet
{
    /**
     * @param list<Question> $questions
     * @param bool           $canGenerate the card offers « Générer maintenant »: drafting an AC or IC with what is known
     */
    public function __construct(
        public array $questions,
        public bool $canGenerate = false,
    ) {
    }

    /**
     * The questions as text, for the model: the assistant's message keeps them in the history.
     */
    public function asText(): string
    {
        $lines = ['Questions :'];
        foreach ($this->questions as $i => $question) {
            $lines[] = \sprintf('%d. %s', $i + 1, $question->asText());
        }

        return implode("\n", $lines);
    }

    /**
     * @return QuestionSetData
     */
    public function toArray(): array
    {
        return [
            'questions' => array_map(static fn (Question $q): array => $q->toArray(), $this->questions),
            'canGenerate' => $this->canGenerate,
        ];
    }

    /**
     * @param QuestionSetData $data
     */
    public static function fromArray(array $data): self
    {
        return new self(array_map(Question::fromArray(...), $data['questions']), $data['canGenerate']);
    }
}
