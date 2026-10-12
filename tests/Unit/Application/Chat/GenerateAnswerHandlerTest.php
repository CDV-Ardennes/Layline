<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Chat;

use App\Application\Chat\GenerateAnswerHandler;
use App\Application\Chat\Message\GenerateAnswer;
use App\Domain\Model\Conversation;
use App\Domain\Model\Role;
use App\Domain\Service\AnswerGenerator;
use App\Tests\Double\InMemoryConversationRepository;
use App\Tests\Double\SpyAnswerStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(GenerateAnswerHandler::class)]
final class GenerateAnswerHandlerTest extends TestCase
{
    private InMemoryConversationRepository $conversations;
    private SpyAnswerStream $stream;
    private MockClock $clock;
    private Conversation $conversation;

    protected function setUp(): void
    {
        $this->conversations = new InMemoryConversationRepository();
        $this->stream = new SpyAnswerStream();
        $this->clock = new MockClock();

        $this->conversation = new Conversation();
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

    /**
     * @param iterable<string> $chunks
     */
    private function handle(iterable $chunks): void
    {
        $generator = new class($chunks) implements AnswerGenerator {
            /** @param iterable<string> $chunks */
            public function __construct(private readonly iterable $chunks)
            {
            }

            public function generate(Conversation $conversation): iterable
            {
                return $this->chunks;
            }
        };

        $handler = new GenerateAnswerHandler($this->conversations, $generator, $this->stream, $this->clock);
        $handler(new GenerateAnswer((string) $this->conversation->id));
    }
}
