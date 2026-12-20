<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationShare;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Repository\ConversationShareRepository;
use App\Tests\Double\TestUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class DoctrineConversationShareRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private ConversationShareRepository $shares;
    private ConversationRepository $conversations;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->shares = self::getContainer()->get(ConversationShareRepository::class);
        $this->conversations = self::getContainer()->get(ConversationRepository::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItFindsAShareByItsTokenAndByItsConversation(): void
    {
        self::mockTime('2026-12-18 09:00:00');
        $conversation = $this->conversation();
        $share = new ConversationShare($conversation);
        $this->shares->save($share);
        $this->em->clear();

        $loaded = $this->shares->findByToken($share->token);

        self::assertNotNull($loaded);
        self::assertNotSame($share, $loaded);
        self::assertEquals($conversation->id, $loaded->conversation->id);
        self::assertEquals(new \DateTimeImmutable('2026-12-18 09:00:00'), $loaded->sharedUntil);
        self::assertEquals(new \DateTimeImmutable('2027-01-17 09:00:00'), $loaded->expiresAt);
        self::assertSame(['What is rule 10?', 'Port gives way to starboard.'], array_map(static fn ($m): string => $m->content, $loaded->snapshot()));
        self::assertSame($loaded, $this->shares->findByConversation($loaded->conversation));
        self::assertNull($this->shares->findByToken(str_repeat('a', 43)));
        self::assertNull($this->shares->findByConversation($this->conversation()));
    }

    public function testDeletingTheConversationDeletesItsShare(): void
    {
        $conversation = $this->conversation();
        $share = new ConversationShare($conversation);
        $this->shares->save($share);

        $this->conversations->remove($conversation);
        $this->em->clear();

        self::assertNull($this->shares->findByToken($share->token));
    }

    private function conversation(): Conversation
    {
        $owner = TestUsers::create('john'.bin2hex(random_bytes(4)));
        $this->em->persist($owner);
        $conversation = new Conversation($owner);
        $conversation->ask('What is rule 10?');
        $conversation->answer('Port gives way to starboard.');
        $this->conversations->save($conversation);

        return $conversation;
    }
}
