<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Exception\ConversationException;
use App\Domain\Model\Conversation;
use App\Domain\Model\Role;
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

    public function testAnUnknownConversationIsNotFound(): void
    {
        $this->expectException(ConversationException::class);

        $this->repository->get(ConversationId::create());
    }
}
