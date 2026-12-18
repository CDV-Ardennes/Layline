<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI\Questions;

use App\Domain\Model\Question;
use App\Domain\Model\QuestionKind;
use App\Domain\Model\QuestionSet;
use App\Infrastructure\AI\Questions\EndTurnOnQuestionsListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Agent\Toolbox\Event\ToolCallsExecuted;
use Symfony\AI\Agent\Toolbox\ToolResult;
use Symfony\AI\Platform\Result\ObjectResult;
use Symfony\AI\Platform\Result\ToolCall;

#[CoversClass(EndTurnOnQuestionsListener::class)]
final class EndTurnOnQuestionsListenerTest extends TestCase
{
    public function testAQuestionCardEndsTheTurn(): void
    {
        $set = new QuestionSet([new Question('Allure', null, QuestionKind::Single, ['au près', 'au portant'])]);
        $event = new ToolCallsExecuted([
            new ToolResult(new ToolCall('call-1', 'lire_cas', ['numero' => 81]), 'Cas 81…'),
            new ToolResult(new ToolCall('call-2', 'poser_questions', []), $set),
        ]);

        new EndTurnOnQuestionsListener()($event);

        self::assertTrue($event->hasResult());
        self::assertEquals(new ObjectResult($set), $event->getResult());
    }

    public function testOtherToolsAndRefusedCardsLetTheModelGoOn(): void
    {
        $event = new ToolCallsExecuted([
            new ToolResult(new ToolCall('call-1', 'lire_cas', ['numero' => 81]), 'Cas 81…'),
            new ToolResult(new ToolCall('call-2', 'poser_questions', []), 'Questions refusées, corrige-les…'),
        ]);

        new EndTurnOnQuestionsListener()($event);

        self::assertFalse($event->hasResult());
    }
}
