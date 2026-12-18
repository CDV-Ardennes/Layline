<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Exception\ConversationException;
use App\Domain\Model\Conversation;
use App\Domain\Model\Question;
use App\Domain\Model\QuestionKind;
use App\Domain\Model\QuestionSet;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\RaceCourse\CoursePresets;
use App\Domain\RaceCourse\Shape;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use App\Tests\Double\TestUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class DoctrineConversationRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private ConversationRepository $repository;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->repository = self::getContainer()->get(ConversationRepository::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItRoundTripsAConversationWithItsMessagesInOrder(): void
    {
        $owner = TestUsers::create();
        $this->em->persist($owner);
        $conversation = new Conversation($owner);
        $conversation->ask('What is rule 10?');
        $conversation->answer('Port gives way to starboard.');
        $conversation->ask('And rule 11?');
        $this->repository->save($conversation);
        $this->em->clear();

        $loaded = $this->repository->get(new ConversationId((string) $conversation->id));

        self::assertNotSame($conversation, $loaded);
        self::assertEquals($conversation->id, $loaded->id);
        self::assertSame('sub-john', $loaded->owner->subject);
        self::assertSame(
            [[Role::User, 'What is rule 10?'], [Role::Assistant, 'Port gives way to starboard.'], [Role::User, 'And rule 11?']],
            array_map(static fn ($m) => [$m->role, $m->content], $loaded->history()),
        );
        self::assertTrue($loaded->isAwaitingAnswer());
    }

    public function testItKeepsTheQuestionCardsAndTheirAnswers(): void
    {
        $owner = TestUsers::create();
        $this->em->persist($owner);
        $conversation = new Conversation($owner);
        $conversation->ask('Jaune et bleu se touchent : qui est en faute ?');
        $set = new QuestionSet([new Question('Délai de réclamation', 'après la dernière arrivée', QuestionKind::Single, ['30 minutes', '60 minutes'], '60 minutes')], canGenerate: true);
        $conversation->answer('Questions : …', $set);
        $conversation->answerQuestions(['60 minutes']);
        $this->repository->save($conversation);
        $this->em->clear();

        $history = $this->repository->get(new ConversationId((string) $conversation->id))->history();

        self::assertEquals($set, $history[1]->questions());
        self::assertNull($history[1]->answers);
        self::assertNull($history[2]->questions());
        self::assertSame([['question' => 'Délai de réclamation', 'answer' => '60 minutes']], $history[2]->answers);
    }

    public function testAnUnknownConversationIsNotFound(): void
    {
        $this->expectException(ConversationException::class);

        $this->repository->get(ConversationId::create());
    }

    public function testItKeepsTheCoursesAndTheDraftedDocumentsOfAConversation(): void
    {
        $owner = TestUsers::create();
        $this->em->persist($owner);
        $conversation = new Conversation($owner);
        $conversation->ask('Rédige les IC avec le parcours L2.');
        $l2 = CoursePresets::build(Shape::L, 2);
        $trapezoid = CoursePresets::build(Shape::Trapezoid, 1, 'Trapèze intérieur', ['1', '4', '1', '2', '3']);
        $conversation->defineCourse($l2);
        $conversation->defineCourse($trapezoid);
        $conversation->draftDocument('ic-type-vl', 'Instructions de course', 'Coupe de printemps', "# IC\n", [$l2]);
        $conversation->answer('Voici les IC.');
        $this->repository->save($conversation);
        $this->em->clear();

        $loaded = $this->repository->get($conversation->id);

        self::assertEquals($l2, $loaded->course('l2'));
        self::assertEquals($trapezoid, $loaded->course('Trapèze intérieur'));
        $document = $loaded->document('ic-type-vl');
        self::assertNotNull($document);
        self::assertSame(['Instructions de course', 'Coupe de printemps', "# IC\n", false], [$document->type, $document->event, $document->markdown, $document->pending]);
        self::assertEquals(['l2' => $l2], $document->courses());
        self::assertSame(['ic-type-vl'], $loaded->history()[1]->documents);
    }

    public function testTheDraftedDocumentsAreDeletedWithTheirConversation(): void
    {
        $owner = TestUsers::create();
        $this->em->persist($owner);
        $conversation = new Conversation($owner);
        $conversation->draftDocument('ac-type-vl', 'Avis de course', null, "# AC\n");
        $this->repository->save($conversation);

        $this->em->getConnection()->executeStatement('DELETE FROM conversation WHERE id = ?', [(string) $conversation->id]);

        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM drafted_document WHERE conversation_id = ?', [(string) $conversation->id]));
    }

    public function testItListsTheOwnersConversationsTheMostRecentlyActiveFirst(): void
    {
        $john = $this->persistUser('john');
        $jane = $this->persistUser('jane');

        $clock = self::mockTime('2026-12-01 09:00:00');
        $older = $this->conversation($john, 'Rule 10?', 'Port gives way.');
        $clock->sleep(3600);
        $newer = $this->conversation($john, 'Rule 11?', 'Windward keeps clear.');
        $clock->sleep(3600);
        $this->conversation($jane, 'Rule 12?', 'Clear astern keeps clear.');
        $clock->sleep(3600);
        // a new question brings the older one back on top
        $older->ask('And rule 14?');
        $this->repository->save($older);
        $newer->entitle('Au vent, sous le vent');
        $this->repository->save($newer);
        $this->em->clear();

        $list = $this->repository->listByOwner($john, 0, 30);

        self::assertSame(
            [[(string) $older->id, null, 'Rule 10?', '2026-12-01 12:00:00'], [(string) $newer->id, 'Au vent, sous le vent', 'Rule 11?', '2026-12-01 10:00:00']],
            array_map(static fn ($s): array => [(string) $s->id, $s->title, $s->firstQuestion, $s->lastMessageAt->format('Y-m-d H:i:s')], $list),
        );
        self::assertSame(['Rule 10?', 'Au vent, sous le vent'], array_map(static fn ($s): string => $s->label(), $list));
    }

    public function testItListsTheConversationsPageByPage(): void
    {
        $john = $this->persistUser('john');
        $clock = self::mockTime('2026-12-01 09:00:00');
        $questions = [];
        for ($i = 1; $i <= 5; ++$i) {
            $this->conversation($john, "Question $i", 'Answer');
            $questions[] = "Question $i";
            $clock->sleep(60);
        }
        $questions = array_reverse($questions);

        $label = static fn ($s): string => $s->label();
        self::assertSame(\array_slice($questions, 0, 2), array_map($label, $this->repository->listByOwner($john, 0, 2)));
        self::assertSame(\array_slice($questions, 2, 2), array_map($label, $this->repository->listByOwner($john, 2, 2)));
        self::assertSame(\array_slice($questions, 4), array_map($label, $this->repository->listByOwner($john, 4, 2)));
        self::assertSame([], $this->repository->listByOwner($john, 6, 2));
    }

    public function testTheFirstQuestionIsCutForTheList(): void
    {
        $john = $this->persistUser('john');
        $this->conversation($john, str_repeat('a', 500), 'Answer');

        self::assertSame(300, mb_strlen((string) $this->repository->listByOwner($john, 0, 30)[0]->firstQuestion));
    }

    public function testRemovingAConversationDeletesItsMessages(): void
    {
        $john = $this->persistUser('john');
        $conversation = $this->conversation($john, 'Rule 10?', 'Port gives way.');
        $id = (string) $conversation->id;

        $this->repository->remove($conversation);
        $this->em->clear();

        self::assertSame([], $this->repository->listByOwner($john, 0, 30));
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM chat_message WHERE conversation_id = ?', [$id]));
        $this->expectException(ConversationException::class);
        $this->repository->get(new ConversationId($id));
    }

    public function testTheUntitledConversationsAreTheAnsweredOnesWithoutATitle(): void
    {
        $john = $this->persistUser('john');
        $untitled = $this->conversation($john, 'Rule 10?', 'Port gives way.');
        $titled = $this->conversation($john, 'Rule 11?', 'Windward keeps clear.');
        $titled->entitle('Au vent');
        $this->repository->save($titled);
        $unanswered = new Conversation($john);
        $unanswered->ask('Rule 12?');
        $this->repository->save($unanswered);

        $ids = array_map(strval(...), iterator_to_array($this->repository->untitled(), false));

        self::assertContains((string) $untitled->id, $ids);
        self::assertNotContains((string) $titled->id, $ids);
        self::assertNotContains((string) $unanswered->id, $ids);
    }

    private function persistUser(string $name): User
    {
        $user = TestUsers::create($name);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function conversation(User $owner, string $question, string $answer): Conversation
    {
        $conversation = new Conversation($owner);
        $conversation->ask($question);
        $conversation->answer($answer);
        $this->repository->save($conversation);

        return $conversation;
    }
}
