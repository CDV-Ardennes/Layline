<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Chat;

use App\Application\Chat\GenerateTitleHandler;
use App\Application\Chat\Message\GenerateTitle;
use App\Domain\Model\Conversation;
use App\Domain\Service\TitleWriter;
use App\Tests\Double\InMemoryConversationRepository;
use App\Tests\Double\SpyAnswerStream;
use App\Tests\Double\TestUsers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GenerateTitleHandler::class)]
final class GenerateTitleHandlerTest extends TestCase
{
    private InMemoryConversationRepository $conversations;
    private SpyAnswerStream $stream;
    private Conversation $conversation;

    /** @var list<array{string, string}> the question and the answer the model was given */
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

    public function testTheModelTitlesTheConversationFromItsFirstQuestionAndAnswer(): void
    {
        $this->handle('« Place à la marque, engagé à l’intérieur. »');

        self::assertSame('Place à la marque, engagé à l’intérieur', $this->conversation->title);
        self::assertSame('Place à la marque, engagé à l’intérieur', $this->conversation->label());
        self::assertSame([[
            'Un bateau engagé à l’intérieur a-t-il droit à la place à la marque ?',
            'Oui, selon la règle 18.2(b), s’il est engagé quand le premier bateau atteint la zone.',
        ]], $this->calls);
        self::assertSame(2, $this->conversations->saves);
        // the open page names its tab with it
        self::assertSame([['title', 'Place à la marque, engagé à l’intérieur']], $this->stream->events);
    }

    public function testAFailureLeavesTheFirstQuestionAsTheLabelAndLetsMessengerRetry(): void
    {
        try {
            $this->handle(new \RuntimeException('Mistral is down'));
            self::fail('The failure must reach Messenger, which retries.');
        } catch (\RuntimeException $e) {
            self::assertSame('Mistral is down', $e->getMessage());
        }

        self::assertNull($this->conversation->title);
        self::assertSame('Un bateau engagé à l’intérieur a-t-il droit à la place à la marque ?', $this->conversation->label());
        self::assertSame([], $this->stream->events);
    }

    public function testAnEmptyTitleLeavesTheFirstQuestion(): void
    {
        $this->handle(' « » ');

        self::assertNull($this->conversation->title);
        self::assertSame(1, $this->conversations->saves);
        self::assertSame([], $this->stream->events);
    }

    public function testATitledConversationKeepsItsTitle(): void
    {
        $this->conversation->entitle('Règle 18');

        $this->handle('Autre titre');

        self::assertSame('Règle 18', $this->conversation->title);
        self::assertSame([], $this->calls);
    }

    public function testAnUnansweredConversationIsNotTitled(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Quelle pénalité pour des insultes envers un juge ?');
        $this->conversations->save($conversation);

        $this->handle('Insultes envers un juge', $conversation);

        self::assertNull($conversation->title);
        self::assertSame([], $this->calls);
    }

    public function testADeletedConversationIsSkipped(): void
    {
        $this->conversations->remove($this->conversation);

        $this->handle('Place à la marque');

        self::assertSame([], $this->calls);
    }

    private function handle(string|\Throwable $title, ?Conversation $conversation = null): void
    {
        $writer = new class($title, $this->calls) implements TitleWriter {
            /** @param list<array{string, string}> $calls */
            public function __construct(private readonly string|\Throwable $title, private array &$calls)
            {
            }

            public function write(string $question, string $answer): string
            {
                $this->calls[] = [$question, $answer];
                if ($this->title instanceof \Throwable) {
                    throw $this->title;
                }

                return $this->title;
            }
        };

        $handler = new GenerateTitleHandler($this->conversations, $writer, $this->stream);
        $handler(new GenerateTitle((string) ($conversation ?? $this->conversation)->id));
    }
}
