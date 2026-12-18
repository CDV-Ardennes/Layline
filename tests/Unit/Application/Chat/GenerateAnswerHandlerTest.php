<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Chat;

use App\Application\Chat\GenerateAnswerHandler;
use App\Application\Chat\Message\GenerateAnswer;
use App\Application\Chat\Message\GenerateTitle;
use App\Domain\Model\Conversation;
use App\Domain\Model\Question;
use App\Domain\Model\QuestionKind;
use App\Domain\Model\QuestionSet;
use App\Domain\Model\Role;
use App\Domain\Service\AnswerChunk;
use App\Domain\Service\AnswerEvent;
use App\Domain\Service\AnswerGenerator;
use App\Domain\Service\Lookup;
use App\Domain\Service\Questions;
use App\Domain\Service\Reasoning;
use App\Tests\Double\InMemoryConversationRepository;
use App\Tests\Double\SpyAnswerStream;
use App\Tests\Double\SpyMessageBus;
use App\Tests\Double\TestUsers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(GenerateAnswerHandler::class)]
final class GenerateAnswerHandlerTest extends TestCase
{
    private InMemoryConversationRepository $conversations;
    private SpyAnswerStream $stream;
    private MockClock $clock;
    private SpyMessageBus $bus;
    private Conversation $conversation;

    protected function setUp(): void
    {
        $this->conversations = new InMemoryConversationRepository();
        $this->stream = new SpyAnswerStream();
        $this->clock = new MockClock();
        $this->bus = new SpyMessageBus();

        $this->conversation = new Conversation(TestUsers::create());
        $this->conversation->ask('What is rule 10?');
        $this->conversations->save($this->conversation);
    }

    public function testItStreamsThenSavesTheAnswer(): void
    {
        $this->handle(['Port ', 'gives way ', 'to starboard.']);

        $history = $this->conversation->history();
        self::assertCount(2, $history);
        self::assertSame(Role::Assistant, $history[1]->role);
        self::assertSame('Port gives way to starboard.', $history[1]->content);

        self::assertSame('Port gives way to starboard.', implode('', $this->stream->deltas()));
        self::assertSame(['done', 'Port gives way to starboard.'], end($this->stream->events));
    }

    public function testTheTitleIsAskedForAfterTheFirstAnswer(): void
    {
        $this->handle(['Port gives way to starboard.']);

        self::assertEquals([new GenerateTitle((string) $this->conversation->id)], $this->bus->dispatched);
    }

    public function testTheTitleIsAskedForOnlyOnce(): void
    {
        $this->handle(['Port gives way to starboard.']);
        $this->conversation->ask('And rule 11?');

        $this->handle(['Windward keeps clear.']);

        self::assertCount(1, $this->bus->dispatched);
    }

    public function testAFailedAnswerAsksForNoTitle(): void
    {
        try {
            $this->handle((static function (): \Generator {
                yield 'Port ';
                throw new \RuntimeException('Mistral is down');
            })());
        } catch (\RuntimeException) {
        }

        self::assertSame([], $this->bus->dispatched);
    }

    public function testAConversationDeletedBeforeItsAnswerIsSkipped(): void
    {
        $this->conversations->remove($this->conversation);

        $this->handle(['Port gives way to starboard.']);

        self::assertSame([], $this->stream->events);
        self::assertSame([], $this->bus->dispatched);
    }

    public function testSmallChunksAreBufferedUntilTheEnd(): void
    {
        $this->handle(['Port ', 'gives way ', 'to starboard.']);

        // The clock does not move and the text is short: a single publish at the end
        self::assertSame(['Port gives way to starboard.'], $this->stream->deltas());
    }

    public function testBufferIsFlushedOnceLargeEnough(): void
    {
        $long = str_repeat('a', 50);

        $this->handle([$long, 'b', 'c']);

        self::assertSame([$long, 'bc'], $this->stream->deltas());
    }

    public function testBufferIsFlushedWhenTheIntervalElapses(): void
    {
        $clock = $this->clock;
        $chunks = (static function () use ($clock): \Generator {
            $clock->sleep(0.2);
            yield 'Port ';
            yield 'gives way';
        })();
        $this->handle($chunks);

        self::assertSame(['Port ', 'gives way'], $this->stream->deltas());
    }

    public function testFailurePublishesAnErrorAndRethrows(): void
    {
        $chunks = (static function (): \Generator {
            yield 'Port ';
            throw new \RuntimeException('Mistral is down');
        })();

        try {
            $this->handle($chunks);
            self::fail('The exception was not rethrown');
        } catch (\RuntimeException $e) {
            self::assertSame('Mistral is down', $e->getMessage());
        }

        self::assertSame(['error', ''], end($this->stream->events));
        self::assertTrue($this->conversation->isAwaitingAnswer());
    }

    public function testAnAlreadyAnsweredConversationIsSkipped(): void
    {
        $this->conversation->answer('Port gives way to starboard.');

        $this->handle(['Should not be used']);

        self::assertSame([], $this->stream->events);
        self::assertCount(2, $this->conversation->history());
    }

    public function testProgressIsPublishedRightAwayAndIsNotPartOfTheAnswer(): void
    {
        $this->handle([new Reasoning('Analyse de la situation…'), new Lookup('Lecture du cas 81…'), 'Port ', new Lookup('Lecture de l’annexe C2.3…'), 'gives way.']);

        self::assertSame(['progress', 'Analyse de la situation…'], $this->stream->events[0]);
        self::assertSame(['progress', 'Lecture du cas 81…'], $this->stream->events[1]);
        self::assertContains(['progress', 'Lecture de l’annexe C2.3…'], $this->stream->events);
        self::assertSame('Port gives way.', $this->conversation->history()[1]->content);
        self::assertSame(['done', 'Port gives way.'], end($this->stream->events));
    }

    public function testAQuestionCardIsSavedWithTheAnswerAndKeptAsTextForTheModel(): void
    {
        $set = new QuestionSet([new Question('Bord du bateau jaune', null, QuestionKind::Single, ['tribord', 'bâbord'])]);

        $this->handle([new Lookup('Préparation des questions…'), new Questions($set)]);

        $answer = $this->conversation->history()[1];
        self::assertSame(Role::Assistant, $answer->role);
        self::assertSame("Questions :\n1. Bord du bateau jaune (un choix : tribord ; bâbord)", $answer->content);
        self::assertEquals($set, $answer->questions());
        self::assertEquals($set, $this->conversation->pendingQuestions());
        self::assertEquals($set, $this->stream->questions);
        self::assertSame([], $this->stream->deltas());
    }

    public function testEmptyChunksAreNeverPublished(): void
    {
        $clock = $this->clock;
        $chunks = (static function () use ($clock): \Generator {
            $clock->sleep(0.2);
            yield '';
            $clock->sleep(0.2);
            yield 'Port gives way.';
        })();

        $this->handle($chunks);

        self::assertSame(['Port gives way.'], $this->stream->deltas());
    }

    /**
     * @param iterable<string|AnswerEvent> $events plain strings stand for answer chunks
     */
    private function handle(iterable $events): void
    {
        $generator = new class($events) implements AnswerGenerator {
            /** @param iterable<string|AnswerEvent> $events */
            public function __construct(private readonly iterable $events)
            {
            }

            public function generate(Conversation $conversation): iterable
            {
                foreach ($this->events as $event) {
                    yield \is_string($event) ? new AnswerChunk($event) : $event;
                }
            }
        };

        $handler = new GenerateAnswerHandler($this->conversations, $generator, $this->stream, $this->clock, $this->bus);
        $handler(new GenerateAnswer((string) $this->conversation->id));
    }
}
