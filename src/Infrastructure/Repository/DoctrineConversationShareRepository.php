<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationShare;
use App\Domain\Repository\ConversationShareRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(ConversationShareRepository::class)]
final class DoctrineConversationShareRepository implements ConversationShareRepository
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function findByToken(string $token): ?ConversationShare
    {
        return $this->em->find(ConversationShare::class, $token);
    }

    public function findByConversation(Conversation $conversation): ?ConversationShare
    {
        return $this->em->getRepository(ConversationShare::class)->findOneBy(['conversation' => $conversation]);
    }

    public function save(ConversationShare $share): void
    {
        $this->em->persist($share);
        $this->em->flush();
    }
}
