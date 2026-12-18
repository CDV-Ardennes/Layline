<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class AnswerQuestionsInput
{
    /**
     * @param array<string|null> $answers     one per question of the pending card, in order; null when left unanswered
     * @param bool               $generateNow « Générer maintenant »: draft the document with the answers given so far
     */
    public function __construct(
        #[Assert\Count(min: 1)]
        #[Assert\All([new Assert\Length(max: 500)])]
        public array $answers = [],
        public bool $generateNow = false,
    ) {
    }
}
