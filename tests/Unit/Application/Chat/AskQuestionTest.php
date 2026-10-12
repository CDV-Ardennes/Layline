<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Chat;

use App\Application\Chat\AskQuestion;
use App\Application\Chat\Message\GenerateAnswer;
use App\Domain\Exception\ConversationException;
use App\Domain\Model\Conversation;
use App\Domain\ValueObject\Id\ConversationId;
use App\Tests\Double\InMemoryConversationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(AskQuestion::class)]
final class AskQuestionTest extends TestCase
{
    private InMemoryConversationRepository $conversations;
    /** @var list<object> */
    private array $dispatched = [];
    private AskQuestion $askQuestion;

    protected function setUp(): void
    {
        $this->conversations = new InMemoryConversationRepository();
        $bus = new class($this->dispatched) implements MessageBusInterface {
            /** @param list<object> $dispatched */
            public function __construct(private array &$dispatched)
            {
            }

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                $this->dispatched[] = $message;

                return new Envelope($message, $stamps);
            }
        };
        $this->askQuestion = new AskQuestion($this->conversations, $bus);
    }

    public function testItStartsAConversationAndQueuesTheAnswer(): void
    {
        $message = ($this->askQuestion)(null, 'What is rule 10?');

        $conversation = $message->conversation;
        self::assertSame($conversation, $this->conversations->get($conversation->id));
        self::assertSame('What is rule 10?', $message->content);
        self::assertEquals([new GenerateAnswer((string) $conversation->id)], $this->dispatched);
    }

    public function testItContinuesAnExistingConversation(): void
    {
        $conversation = new Conversation();
        $conversation->ask('What is rule 10?');
        $conversation->answer('Port gives way to starboard.');
        $this->conversations->save($conversation);

        ($this->askQuestion)($conversation->id, 'And rule 11?');

        self::assertCount(3, $conversation->history());
        self::assertEquals([new GenerateAnswer((string) $conversation->id)], $this->dispatched);
    }

    public function testItFailsForAnUnknownConversation(): void
    {
        $this->expectException(ConversationException::class);

        ($this->askQuestion)(ConversationId::create(), 'What is rule 10?');
    }

    public function testNothingIsQueuedForAnInvalidQuestion(): void
    {
        try {
            ($this->askQuestion)(null, '   ');
            self::fail('ConversationException was not thrown');
        } catch (ConversationException) {
            self::assertSame([], $this->dispatched);
            self::assertSame(0, $this->conversations->saves);
        }
    }
}
