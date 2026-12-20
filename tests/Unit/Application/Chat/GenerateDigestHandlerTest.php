<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Chat;

use App\Application\Chat\GenerateDigestHandler;
use App\Application\Chat\Message\GenerateDigest;
use App\Domain\Model\Conversation;
use App\Domain\Service\DigestWriter;
use App\Tests\Double\InMemoryConversationRepository;
use App\Tests\Double\SpyAnswerStream;
use App\Tests\Double\TestUsers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(GenerateDigestHandler::class)]
final class GenerateDigestHandlerTest extends TestCase
{
    private const string DIGEST = "## Situation\n\nUn bateau engagé à l’intérieur.\n\n## Conclusions\n\nIl a droit à la place.\n\n## Règles et cas cités\n\n- RCV 18.2(b) : place à la marque.";

    private InMemoryConversationRepository $conversations;
    private SpyAnswerStream $stream;
    private Conversation $conversation;

    /** @var list<Conversation> the conversations the model summarised */
    private array $calls = [];

    protected function setUp(): void
    {
        $this->conversations = new InMemoryConversationRepository();
        $this->stream = new SpyAnswerStream();

        $this->conversation = new Conversation(TestUsers::create());
        $this->conversation->ask('Un bateau engagé à l’intérieur a-t-il droit à la place à la marque ?');
        $this->conversation->answer('Oui, selon la règle 18.2(b), s’il est engagé quand le premier bateau atteint la zone.');
        $this->conversations->save($this->conversation);
    }

    public function testTheModelSummarisesTheConversationAndThePageIsTold(): void
    {
        $this->handle(self::DIGEST);

        self::assertSame([$this->conversation], $this->calls);
        self::assertSame(self::DIGEST, $this->conversation->digest);
        self::assertTrue($this->conversation->hasFreshDigest());
        self::assertSame(2, $this->conversations->saves);
        self::assertSame([['digest', (string) $this->conversation->id]], $this->stream->events);
    }

    public function testAFreshSummaryIsNotWrittenAgain(): void
    {
        $this->conversation->digest('## Situation', $this->conversation->lastMessageAt);

        $this->handle(self::DIGEST);

        self::assertSame([], $this->calls);
        self::assertSame('## Situation', $this->conversation->digest);
        // asked twice: the page still downloads it
        self::assertSame([['digest', (string) $this->conversation->id]], $this->stream->events);
    }

    public function testAStaleSummaryIsWrittenAgain(): void
    {
        $this->conversation->digest('## Situation', $this->conversation->lastMessageAt->modify('-1 minute'));

        $this->handle(self::DIGEST);

        self::assertSame(self::DIGEST, $this->conversation->digest);
        self::assertTrue($this->conversation->hasFreshDigest());
    }

    public function testAFailureIsShownAndNotRetried(): void
    {
        // nothing thrown: Messenger doesn't retry, the user asks again
        $this->handle(new \RuntimeException('Mistral is down'));

        self::assertNull($this->conversation->digest);
        self::assertSame(1, $this->conversations->saves);
        self::assertSame([['digest-failed', (string) $this->conversation->id]], $this->stream->events);
    }

    public function testAnEmptySummaryIsAFailure(): void
    {
        $this->handle(" \n");

        self::assertNull($this->conversation->digest);
        self::assertSame(1, $this->conversations->saves);
        self::assertSame([['digest-failed', (string) $this->conversation->id]], $this->stream->events);
    }

    public function testAConversationAwaitingAnAnswerIsNotSummarised(): void
    {
        $this->conversation->ask('Et s’il n’est pas engagé ?');

        $this->handle(self::DIGEST);

        self::assertSame([], $this->calls);
        self::assertNull($this->conversation->digest);
        self::assertSame([['digest-failed', (string) $this->conversation->id]], $this->stream->events);
    }

    public function testADeletedConversationIsSkipped(): void
    {
        $this->conversations->remove($this->conversation);

        $this->handle(self::DIGEST);

        self::assertSame([], $this->calls);
        self::assertSame([], $this->stream->events);
    }

    private function handle(string|\Throwable $digest): void
    {
        $writer = new class($digest, $this->calls) implements DigestWriter {
            /** @param list<Conversation> $calls */
            public function __construct(private readonly string|\Throwable $digest, private array &$calls)
            {
            }

            public function write(Conversation $conversation): string
            {
                $this->calls[] = $conversation;
                if ($this->digest instanceof \Throwable) {
                    throw $this->digest;
                }

                return $this->digest;
            }
        };

        $handler = new GenerateDigestHandler($this->conversations, $writer, $this->stream, new NullLogger());
        $handler(new GenerateDigest((string) $this->conversation->id));
    }
}
