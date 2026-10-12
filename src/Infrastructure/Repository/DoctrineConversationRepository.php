<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\ConversationException;
use App\Domain\Model\Conversation;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(ConversationRepository::class)]
final class DoctrineConversationRepository implements ConversationRepository
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function get(ConversationId $id): Conversation
    {
        return $this->em->find(Conversation::class, $id) ?? throw ConversationException::notFound($id);
    }

    public function save(Conversation $conversation): void
    {
        $this->em->persist($conversation);
        $this->em->flush();
    }
}
