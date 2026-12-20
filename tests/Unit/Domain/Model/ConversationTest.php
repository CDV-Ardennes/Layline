<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\ConversationException;
use App\Domain\Model\ChatMessage;
use App\Domain\Model\Conversation;
use App\Domain\Model\DraftedDocument;
use App\Domain\Model\Question;
use App\Domain\Model\QuestionKind;
use App\Domain\Model\QuestionSet;
use App\Domain\Model\Role;
use App\Domain\RaceCourse\CoursePresets;
use App\Domain\RaceCourse\Shape;
use App\Tests\Double\TestUsers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(Conversation::class)]
#[CoversClass(ChatMessage::class)]
#[CoversClass(DraftedDocument::class)]
final class ConversationTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testTheLastMessageDatesTheLastActivity(): void
    {
        $clock = self::mockTime('2026-12-18 09:00:00');
        $conversation = new Conversation(TestUsers::create());
        self::assertEquals(new \DateTimeImmutable('2026-12-18 09:00:00'), $conversation->lastMessageAt);

        $clock->sleep(60);
        $conversation->ask('What is rule 10?');
        self::assertEquals(new \DateTimeImmutable('2026-12-18 09:01:00'), $conversation->lastMessageAt);

        $clock->sleep(60);
        $conversation->answer('Port gives way to starboard.');
        self::assertEquals(new \DateTimeImmutable('2026-12-18 09:02:00'), $conversation->lastMessageAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-18 09:00:00'), $conversation->createdAt);
    }

    public function testTheLabelIsTheFirstQuestionUntilTheTitle(): void
    {
        $conversation = new Conversation(TestUsers::create());
        self::assertNull($conversation->firstQuestion());
        self::assertSame('', $conversation->label());

        $conversation->ask('What is rule 10?');
        $conversation->answer('Port gives way to starboard.');
        $conversation->ask('And rule 11?');
        self::assertSame('What is rule 10?', $conversation->label());

        $conversation->entitle('Bâbord et tribord');
        self::assertSame('Bâbord et tribord', $conversation->label());
    }

    #[TestWith(['Place à la marque, engagé à l’intérieur', 'Place à la marque, engagé à l’intérieur'])]
    #[TestWith(['« Place à la marque, engagé à l’intérieur. »', 'Place à la marque, engagé à l’intérieur'])]
    #[TestWith(['"IC régate 5C dériveurs, Bairon"', 'IC régate 5C dériveurs, Bairon'])]
    #[TestWith(["  **Pavillon U\n au signal préparatoire** !", 'Pavillon U au signal préparatoire'])]
    #[TestWith(['Vidéo comme preuve ?', 'Vidéo comme preuve'])]
    #[TestWith(['Temps cible…', 'Temps cible'])]
    #[TestWith(['Jauge du mât et de la voile en dû', 'Jauge du mât et de la voile en dû'])]
    public function testTheTitleIsCleanedOfQuotesAndFinalPunctuation(string $written, string $title): void
    {
        $conversation = new Conversation(TestUsers::create());

        $conversation->entitle($written);

        self::assertSame($title, $conversation->title);
    }

    public function testAnEmptyTitleIsIgnored(): void
    {
        $conversation = new Conversation(TestUsers::create());

        $conversation->entitle(' « . » ');

        self::assertNull($conversation->title);
    }

    public function testATooLongTitleIsCut(): void
    {
        $conversation = new Conversation(TestUsers::create());

        $conversation->entitle(str_repeat('mot ', 50));

        self::assertSame(Conversation::TITLE_MAX_LENGTH, mb_strlen((string) $conversation->title));
        self::assertStringEndsWith('…', (string) $conversation->title);
    }

    public function testTheFirstAnswerIsTheMomentOfTheTitle(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('What is rule 10?');
        self::assertFalse($conversation->hasFirstAnswer());

        $conversation->answer('Port gives way to starboard.');
        self::assertTrue($conversation->hasFirstAnswer());

        $conversation->ask('And rule 11?');
        $conversation->answer('Windward keeps clear.');
        self::assertFalse($conversation->hasFirstAnswer());
    }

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

    public function testAQuestionCardWaitsForItsAnswers(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Jaune et bleu se touchent : qui est en faute ?');
        self::assertNull($conversation->pendingQuestions());

        $conversation->answer('Questions : …', $set = self::card());

        self::assertEquals($set, $conversation->pendingQuestions());
        self::assertFalse($conversation->isAwaitingAnswer());
    }

    public function testTheAnswersToACardAreOneMessageTheModelReadsAndARecap(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Jaune et bleu se touchent : qui est en faute ?');
        $conversation->answer('Questions : …', self::card());

        $message = $conversation->answerQuestions([' tribord ', Question::DONT_KNOW, 'ILCA 7, 420']);

        self::assertSame(Role::User, $message->role);
        self::assertSame("Réponses :\n- Bord du bateau jaune : tribord\n- Engagés : Je ne sais pas\n- Classes : ILCA 7, 420", $message->content);
        self::assertSame([
            ['question' => 'Bord du bateau jaune', 'answer' => 'tribord'],
            ['question' => 'Engagés', 'answer' => 'Je ne sais pas'],
            ['question' => 'Classes', 'answer' => 'ILCA 7, 420'],
        ], $message->answers);
        self::assertTrue($conversation->isAwaitingAnswer());
        self::assertNull($conversation->pendingQuestions());
    }

    public function testGeneratingNowLeavesTheUnansweredQuestionsOut(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Rédige les IC type VL.');
        $conversation->answer('Questions : …', self::card());

        $message = $conversation->answerQuestions(['tribord', null, ''], generateNow: true);

        self::assertSame("Réponses :\n- Bord du bateau jaune : tribord\n".Conversation::GENERATE_NOW, $message->content);
        self::assertSame([
            ['question' => 'Bord du bateau jaune', 'answer' => 'tribord'],
            ['question' => 'Engagés', 'answer' => null],
            ['question' => 'Classes', 'answer' => null],
        ], $message->answers);
    }

    public function testGeneratingNowWithoutAnyAnswer(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Rédige les IC type VL.');
        $conversation->answer('Questions : …', self::card());

        self::assertSame(Conversation::GENERATE_NOW, $conversation->answerQuestions([null, null, null], generateNow: true)->content);
    }

    /**
     * @param list<string|null> $answers
     */
    #[TestWith([['tribord', 'oui']], 'too few answers')]
    #[TestWith([['tribord', 'oui', '420', 'ILCA 7']], 'too many answers')]
    #[TestWith([['tribord', null, '420']], 'an unanswered question')]
    #[TestWith([['tribord', '  ', '420']], 'a blank answer')]
    public function testTheAnswersMustMatchTheQuestionsOfTheCard(array $answers): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Jaune et bleu se touchent : qui est en faute ?');
        $conversation->answer('Questions : …', self::card());

        $this->expectException(ConversationException::class);

        $conversation->answerQuestions($answers);
    }

    public function testThereIsNoCardToAnswerAfterAnOrdinaryAnswer(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('What is rule 10?');
        $conversation->answer('Port gives way to starboard.');

        $this->expectException(ConversationException::class);

        $conversation->answerQuestions(['tribord']);
    }

    public function testAConversationIsSummarisedOnceItHasAnAnswer(): void
    {
        $conversation = new Conversation(TestUsers::create());
        self::assertFalse($conversation->canBeDigested());

        $conversation->ask('What is rule 10?');
        self::assertFalse($conversation->canBeDigested(), 'no answer yet');

        $conversation->answer('Port gives way to starboard.');
        self::assertTrue($conversation->canBeDigested());

        $conversation->ask('And rule 11?');
        self::assertFalse($conversation->canBeDigested(), 'its answer is being written');
    }

    public function testAConversationWaitingForTheAnswersOfACardCanBeSummarised(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Jaune et bleu se touchent : qui est en faute ?');
        $conversation->answer('Questions : …', self::card());

        self::assertTrue($conversation->canBeDigested());
    }

    public function testTheSummaryIsFreshUntilTheNextMessage(): void
    {
        $clock = self::mockTime('2026-12-20 09:00:00');
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('What is rule 10?');
        $conversation->answer('Port gives way to starboard.');
        self::assertFalse($conversation->hasFreshDigest());

        $conversation->digest("  ## Situation\n\nDeux bateaux.  \n", $conversation->lastMessageAt);
        self::assertSame("## Situation\n\nDeux bateaux.", $conversation->digest);
        self::assertEquals(new \DateTimeImmutable('2026-12-20 09:00:00'), $conversation->digestUpTo);
        self::assertTrue($conversation->hasFreshDigest());

        $clock->sleep(60);
        $conversation->ask('And rule 11?');
        self::assertFalse($conversation->hasFreshDigest());
        // the stale summary stays, for its PDF, until the next one
        self::assertSame("## Situation\n\nDeux bateaux.", $conversation->digest);
    }

    public function testASummaryWrittenBeforeTheLastMessageIsStale(): void
    {
        $clock = self::mockTime('2026-12-20 09:00:00');
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('What is rule 10?');
        $conversation->answer('Port gives way to starboard.');
        $upTo = $conversation->lastMessageAt;

        // a question and its answer while the model was writing
        $clock->sleep(60);
        $conversation->ask('And rule 11?');
        $conversation->answer('Windward keeps clear.');
        $conversation->digest('## Situation', $upTo);

        self::assertFalse($conversation->hasFreshDigest());
    }

    public function testAnEmptySummaryIsIgnored(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('What is rule 10?');
        $conversation->answer('Port gives way to starboard.');

        $conversation->digest(" \n ", $conversation->lastMessageAt);

        self::assertNull($conversation->digest);
        self::assertFalse($conversation->hasFreshDigest());
    }

    public function testAConversationAwaitingAnAnswerCantBeSummarised(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('What is rule 10?');

        $this->expectException(ConversationException::class);

        $conversation->digest('## Situation', $conversation->lastMessageAt);
    }

    private static function card(): QuestionSet
    {
        return new QuestionSet([
            new Question('Bord du bateau jaune', null, QuestionKind::Single, ['tribord', 'bâbord']),
            new Question('Engagés', null, QuestionKind::Single, ['oui', 'non']),
            new Question('Classes', null, QuestionKind::Multiple, ['ILCA 7', '420']),
        ]);
    }
}
