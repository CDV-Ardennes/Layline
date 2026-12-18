<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\ConversationException;
use App\Domain\Model\ChatMessage;
use App\Domain\Model\Conversation;
use App\Domain\Model\DraftedDocument;
use App\Domain\Model\Role;
use App\Domain\RaceCourse\CoursePresets;
use App\Domain\RaceCourse\Shape;
use App\Tests\Double\TestUsers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Conversation::class)]
#[CoversClass(ChatMessage::class)]
#[CoversClass(DraftedDocument::class)]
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

    public function testACourseDrawnAgainUnderItsNameReplacesThePreviousOne(): void
    {
        $conversation = new Conversation(TestUsers::create());

        $conversation->defineCourse(CoursePresets::build(Shape::Trapezoid, 2, 'Trapèze'));
        $conversation->defineCourse(CoursePresets::build(Shape::Trapezoid, 3, 'trapèze'));

        self::assertSame(3, $conversation->course('Trapèze')?->laps);
        self::assertSame(3, $conversation->course('trapeze')?->laps, 'found by its slug too');
        self::assertNull($conversation->course('L2'));
    }

    public function testTheLastDraftOfATemplateReplacesThePreviousOne(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $l2 = CoursePresets::build(Shape::L, 2);

        $first = $conversation->draftDocument('ic-type-vl', 'Instructions de course', 'Coupe de printemps', "# IC\n", [$l2]);
        $last = $conversation->draftDocument('ic-type-vl', 'Instructions de course', '  ', "# IC v2\n");

        self::assertSame($first, $last);
        self::assertSame("# IC v2\n", $conversation->document('ic-type-vl')?->markdown);
        self::assertNull($last->event, 'a blank event name is no name');
        self::assertSame([], $last->courses());
        self::assertNull($conversation->document('ac-type-vl'));
    }

    public function testAnAnswerOffersTheDocumentsDraftedForIt(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Rédige l’AC et les IC.');
        $conversation->draftDocument('ac-type-vl', 'Avis de course', null, "# AC\n");
        $conversation->draftDocument('ic-type-vl', 'Instructions de course', null, "# IC\n");

        self::assertSame(['ac-type-vl', 'ic-type-vl'], $conversation->answer('Voici l’AC et les IC.')->documents);

        $conversation->ask('Corrige la date des IC.');
        $conversation->draftDocument('ic-type-vl', 'Instructions de course', null, "# IC v2\n");
        self::assertSame(['ic-type-vl'], $conversation->answer('Voici les IC corrigées.')->documents);

        $conversation->ask('Merci !');
        self::assertSame([], $conversation->answer('Avec plaisir.')->documents);
    }
}
