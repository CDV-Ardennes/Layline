<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\ConversationException;
use App\Domain\Model\ChatMessage;
use App\Domain\Model\Conversation;
use App\Domain\Model\Role;
use App\Tests\Double\TestUsers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Conversation::class)]
#[CoversClass(ChatMessage::class)]
final class ConversationTest extends TestCase
{
    public function testANewConversationIsEmpty(): void
    {
        $conversation = new Conversation(TestUsers::create());

        self::assertSame([], $conversation->history());
        self::assertFalse($conversation->isAwaitingAnswer());
    }

    public function testAskingRecordsATrimmedUserMessage(): void
    {
        $conversation = new Conversation(TestUsers::create());

        $message = $conversation->ask("  What is rule 10?\n");

        self::assertSame(Role::User, $message->role);
        self::assertSame('What is rule 10?', $message->content);
        self::assertSame($conversation, $message->conversation);
        self::assertSame([$message], $conversation->history());
        self::assertTrue($conversation->isAwaitingAnswer());
    }

    #[TestWith([''])]
    #[TestWith(["  \n\t"])]
    public function testAnEmptyQuestionIsRejected(string $question): void
    {
        $this->expectException(ConversationException::class);

        new Conversation(TestUsers::create())->ask($question);
    }

    public function testAnsweringRecordsAnAssistantMessageAfterTheQuestion(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $question = $conversation->ask('What is rule 10?');

        $answer = $conversation->answer('Port gives way to starboard.');

        self::assertSame(Role::Assistant, $answer->role);
        self::assertSame([$question, $answer], $conversation->history());
        self::assertFalse($conversation->isAwaitingAnswer());
    }

    public function testThereIsNothingToAnswerWithoutAPendingQuestion(): void
    {
        $this->expectException(ConversationException::class);

        new Conversation(TestUsers::create())->answer('Port gives way to starboard.');
    }

    public function testAnsweredQuestionCannotBeAnsweredTwice(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('What is rule 10?');
        $conversation->answer('Port gives way to starboard.');

        $this->expectException(ConversationException::class);

        $conversation->answer('Again.');
    }

    public function testItIsOwnedByTheUserWhoStartedIt(): void
    {
        $john = TestUsers::create('john');
        $conversation = new Conversation($john);

        self::assertTrue($conversation->isOwnedBy($john));
        self::assertFalse($conversation->isOwnedBy(TestUsers::create('jane')));
    }

    public function testAskingAgainWhileAnAnswerIsPendingIsAllowed(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $first = $conversation->ask('What is rule 10?');

        $second = $conversation->ask('And rule 11?');

        self::assertSame([$first, $second], $conversation->history());
        self::assertTrue($conversation->isAwaitingAnswer());
    }
}
