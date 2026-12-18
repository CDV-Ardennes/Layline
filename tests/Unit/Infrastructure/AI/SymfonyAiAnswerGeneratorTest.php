<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI;

use App\Domain\Model\Conversation;
use App\Domain\Model\Question;
use App\Domain\Model\QuestionKind;
use App\Domain\Model\QuestionSet;
use App\Domain\Service\AnswerChunk;
use App\Domain\Service\Lookup;
use App\Domain\Service\Questions;
use App\Domain\Service\Reasoning;
use App\Infrastructure\AI\ConversationContext;
use App\Infrastructure\AI\Questions\EndTurnOnQuestionsListener;
use App\Infrastructure\AI\Questions\PoserQuestionsTool;
use App\Infrastructure\AI\SymfonyAiAnswerGenerator;
use App\Tests\Double\InMemoryConversationRepository;
use App\Tests\Double\TestUsers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Agent\Agent;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Agent\Execution\Execution;
use Symfony\AI\Agent\Execution\Update\Progress;
use Symfony\AI\Agent\Toolbox\Event\ToolCallsExecuted;
use Symfony\AI\Agent\Toolbox\Toolbox;
use Symfony\AI\Platform\Message\AssistantMessage;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\UserMessage;
use Symfony\AI\Platform\Model;
use Symfony\AI\Platform\Result\Stream\Delta\TextDelta;
use Symfony\AI\Platform\Result\Stream\Delta\ThinkingDelta;
use Symfony\AI\Platform\Result\StreamResult;
use Symfony\AI\Platform\Result\ToolCall;
use Symfony\AI\Platform\Result\ToolCallResult;
use Symfony\AI\Platform\Test\InMemoryPlatform;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Validator\Validation;

#[CoversClass(SymfonyAiAnswerGenerator::class)]
#[CoversClass(ConversationContext::class)]
final class SymfonyAiAnswerGeneratorTest extends TestCase
{
    public function testItStreamsTheTextOfTheAnswerToTheWholeHistory(): void
    {
        $input = null;
        $platform = new InMemoryPlatform(static function (Model $model, array|string|object $messages, array $options) use (&$input): StreamResult {
            $input = $messages;

            return new StreamResult((static function (): \Generator {
                yield new ThinkingDelta('Rule 11 is about…');
                yield new TextDelta('Windward boat ');
                yield new TextDelta('keeps clear.');
            })());
        });

        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('What is rule 10?');
        $conversation->answer('Port gives way to starboard.');
        $conversation->ask('And rule 11?');

        $chunks = [...new SymfonyAiAnswerGenerator(new Agent($platform, 'mistral-small-latest'), self::context())->generate($conversation)];

        self::assertEquals([new Reasoning('Analyse de la situation…'), new AnswerChunk('Windward boat '), new AnswerChunk('keeps clear.')], $chunks);

        self::assertInstanceOf(MessageBag::class, $input);
        $messages = $input->getMessages();
        self::assertCount(3, $messages);
        self::assertInstanceOf(UserMessage::class, $messages[0]);
        self::assertInstanceOf(AssistantMessage::class, $messages[1]);
        self::assertSame('Port gives way to starboard.', $messages[1]->asText());
        self::assertInstanceOf(UserMessage::class, $messages[2]);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('toolCalls')]
    public function testReasoningAndToolCallsBecomeProgress(string $tool, array $arguments, string $label): void
    {
        $agent = new class(new ToolCall('call-1', $tool, $arguments)) implements AgentInterface {
            public function __construct(private readonly ToolCall $call)
            {
            }

            public function call(string|MessageBag|UserMessage $input, array $options = []): Execution
            {
                $call = $this->call;

                return new Execution(static function () use ($call): \Generator {
                    yield new Progress('model_request', 'Invoking model.');
                    yield new Progress('tool_call', 'Executing tool.', $call);
                    yield new Progress('model_request', 'Invoking model.');
                    yield new Progress('delta', 'Received a streamed delta.', new ThinkingDelta('Je vérifie le cas…'));
                    yield new Progress('delta', 'Received a streamed delta.', new TextDelta('Réponse.'));
                    yield new Progress('model_request', 'Invoking model.'); // once writing, no more progress
                }, true);
            }

            public function getName(): string
            {
                return 'referee';
            }
        };

        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Que dit le cas 81 ?');

        self::assertEquals(
            [new Reasoning('Analyse de la situation…'), new Lookup($label), new Reasoning('Analyse des textes consultés…'), new AnswerChunk('Réponse.')],
            [...new SymfonyAiAnswerGenerator($agent, self::context())->generate($conversation)],
        );
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function toolCalls(): iterable
    {
        yield 'case' => ['lire_cas', ['numero' => 81], 'Lecture du cas 81…'];
        yield 'appendix rule' => ['lire_annexe', ['reference' => 'C2.3'], 'Lecture de l’annexe C2.3…'];
        yield 'search in cases' => ['rechercher', ['requete' => 'marque', 'type' => 'cas'], 'Recherche dans le Livre des cas…'];
        yield 'search in appendices' => ['rechercher', ['requete' => 'windsurf', 'type' => 'annexe'], 'Recherche dans les annexes…'];
        yield 'search in documents' => ['rechercher', ['requete' => 'vidéo', 'type' => 'document'], 'Recherche dans les documents de l’arbitrage…'];
        yield 'search everywhere' => ['rechercher', ['requete' => 'marque'], 'Recherche dans les cas, les annexes et les documents…'];
        yield 'document section' => ['lire_document', ['reference' => 'Manuel du juge F.4.8'], 'Lecture de Manuel du juge F.4.8…'];
        yield 'target time' => ['temps_cible', ['classe' => 'ILCA 7'], 'Calcul du temps de course…'];
        yield 'current' => ['effet_courant', ['vent_noeuds' => 12.0], 'Calcul de l’effet du courant…'];
        yield 'course' => ['tracer_parcours', ['nom' => 'L2'], 'Tracé du parcours L2…'];
        yield 'question card' => ['poser_questions', ['questions' => []], 'Préparation des questions…'];
    }

    public function testTheToolsWorkOnTheConversationUntilTheAnswerIsGenerated(): void
    {
        $context = self::context();
        $seen = [];
        $agent = new class($context, $seen) implements AgentInterface {
            /**
             * @param list<Conversation|null> $seen
             */
            public function __construct(private readonly ConversationContext $context, private array &$seen)
            {
            }

            public function call(string|MessageBag|UserMessage $input, array $options = []): Execution
            {
                return new Execution(function (): \Generator {
                    yield new Progress('tool_call', 'Executing tool.', new ToolCall('call-1', 'tracer_parcours', ['nom' => 'L2']));
                    $this->seen[] = $this->context->conversation(); // the tool runs here
                    yield new Progress('delta', 'Received a streamed delta.', new TextDelta('Réponse.'));
                }, true);
            }

            public function getName(): string
            {
                return 'referee';
            }
        };
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Trace le parcours L2.');

        [...new SymfonyAiAnswerGenerator($agent, $context)->generate($conversation)];

        self::assertSame([$conversation], $seen);
        self::assertNull($context->conversation());
    }

    public function testTheTurnEndsOnAQuestionCardWithoutCallingTheModelAgain(): void
    {
        $calls = 0;
        $platform = new InMemoryPlatform(static function () use (&$calls): ToolCallResult {
            ++$calls;

            return new ToolCallResult([new ToolCall('call-1', 'poser_questions', ['questions' => [
                ['libelle' => 'Bord du bateau jaune', 'type' => 'choix', 'choix' => ['tribord', 'bâbord']],
                ['libelle' => 'Engagés ?', 'type' => 'choix', 'choix' => ['oui', 'non'], 'aide' => 'au moment du contact'],
            ]])]);
        });
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(ToolCallsExecuted::class, new EndTurnOnQuestionsListener());
        $toolbox = new Toolbox([new PoserQuestionsTool(Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator())], eventDispatcher: $dispatcher);
        $agent = new Agent($platform, 'mistral-small-latest', toolbox: $toolbox, eventDispatcher: $dispatcher);

        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Jaune et bleu se touchent au près : qui est en faute ?');

        $events = [...new SymfonyAiAnswerGenerator($agent, self::context())->generate($conversation)];

        self::assertSame(1, $calls);
        self::assertEquals([
            new Reasoning('Analyse de la situation…'),
            new Lookup('Préparation des questions…'),
            new Questions(new QuestionSet([
                new Question('Bord du bateau jaune', null, QuestionKind::Single, ['tribord', 'bâbord']),
                new Question('Engagés ?', 'au moment du contact', QuestionKind::Single, ['oui', 'non']),
            ])),
        ], $events);
    }

    private static function context(): ConversationContext
    {
        return new ConversationContext(new InMemoryConversationRepository());
    }
}
