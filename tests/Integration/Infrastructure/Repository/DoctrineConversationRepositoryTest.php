<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Exception\ConversationException;
use App\Domain\Model\Conversation;
use App\Domain\Model\Question;
use App\Domain\Model\QuestionKind;
use App\Domain\Model\QuestionSet;
use App\Domain\Model\Role;
use App\Domain\RaceCourse\CoursePresets;
use App\Domain\RaceCourse\Shape;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use App\Tests\Double\TestUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineConversationRepositoryTest extends KernelTestCase
{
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
}
