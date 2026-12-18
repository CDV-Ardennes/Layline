<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Questions;

use App\Domain\Model\Question;
use App\Domain\Model\QuestionSet;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;
use Symfony\AI\Platform\Contract\JsonSchema\Attribute\Schema;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsTool(
    'poser_questions',
    'Pose à l’utilisateur les questions dont tu as besoin, sous forme d’une carte : une question à la fois, avec des boutons pour les choix. Chaque question propose aussi « Autre… » (réponse libre) et « Je ne sais pas ». Ton tour s’arrête après cet outil : n’écris rien d’autre. Les réponses arrivent dans le message suivant de l’utilisateur, une ligne par question (« Bord du bateau jaune : tribord »).',
)]
final class PoserQuestionsTool
{
    /** a card stays short: on a phone, more questions would be answered less carefully */
    public const int MAX_QUESTIONS = 5;

    public function __construct(private readonly ValidatorInterface $validator)
    {
    }

    /**
     * @param list<QuestionInput> $questions    les questions, de 1 à 5, dans l’ordre où les poser
     * @param bool                $peut_generer pour la rédaction d’un AC ou des IC seulement : la carte propose « Générer maintenant »
     *
     * @return QuestionSet|string the card, which ends the turn (EndTurnOnQuestionsListener), or what to correct
     */
    public function __invoke(
        #[Schema(minItems: 1, maxItems: self::MAX_QUESTIONS)]
        array $questions,
        bool $peut_generer = false,
    ): QuestionSet|string {
        $violations = $this->validator->validate($questions, [
            new Assert\Count(min: 1, max: self::MAX_QUESTIONS, minMessage: 'Pose au moins une question.', maxMessage: 'Au plus {{ limit }} questions par carte : pose les suivantes après les réponses.'),
            new Assert\Valid(),
        ]);
        if (\count($violations) > 0) {
            $errors = [];
            foreach ($violations as $violation) {
                $errors[] = \sprintf('%s %s', $violation->getPropertyPath(), $violation->getMessage());
            }

            return 'Questions refusées, corrige-les puis rappelle poser_questions : '.implode(' ; ', array_map('trim', $errors));
        }

        return new QuestionSet(array_map(static fn (QuestionInput $q): Question => $q->toQuestion(), $questions), $peut_generer);
    }
}
