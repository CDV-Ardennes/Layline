<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Questions;

use App\Domain\Model\QuestionSet;
use Symfony\AI\Agent\Toolbox\Event\ToolCallsExecuted;
use Symfony\AI\Platform\Result\ObjectResult;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Ends the assistant's turn on a question card (poser_questions): the model is not called again with the tool
 * result, the card is the answer. The agent's last update carries it (SymfonyAiAnswerGenerator).
 */
#[AsEventListener]
final class EndTurnOnQuestionsListener
{
    public function __invoke(ToolCallsExecuted $event): void
    {
        foreach ($event->getToolResults() as $toolResult) {
            $set = $toolResult->getResult();
            if ($set instanceof QuestionSet) {
                $event->setResult(new ObjectResult($set));

                return;
            }
        }
    }
}
