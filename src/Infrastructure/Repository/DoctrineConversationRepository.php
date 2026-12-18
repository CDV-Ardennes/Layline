<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\ConversationException;
use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationSummary;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(ConversationRepository::class)]
final class DoctrineConversationRepository implements ConversationRepository
{
    /** the first question is cut there: the list shows two lines of it at most */
    private const int FIRST_QUESTION_LENGTH = 300;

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

    public function remove(Conversation $conversation): void
    {
        // the messages and the drafted documents go with it (orphanRemoval, and ON DELETE CASCADE in the database)
        $this->em->remove($conversation);
        $this->em->flush();
    }

    public function listByOwner(User $owner, int $offset, int $limit): array
    {
        // Plain SQL: a summary per conversation, without loading its messages. The index
        // conversation_owner_last_message_idx serves the order, chat_message_conversation_created_idx the first question.
        $rows = $this->em->getConnection()->fetchAllAssociative(
            <<<'SQL'
                SELECT c.id, c.title, c.last_message_at,
                       (SELECT left(m.content, :length) FROM chat_message m
                        WHERE m.conversation_id = c.id
                        ORDER BY m.created_at, m.id
                        LIMIT 1) AS first_question
                FROM conversation c
                WHERE c.owner_id = :owner
                ORDER BY c.last_message_at DESC, c.id DESC
                LIMIT :limit OFFSET :offset
                SQL,
            ['owner' => $owner->id, 'length' => self::FIRST_QUESTION_LENGTH, 'limit' => $limit, 'offset' => $offset],
            ['owner' => 'user_id', 'length' => ParameterType::INTEGER, 'limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER],
        );

        $platform = $this->em->getConnection()->getDatabasePlatform();
        $dates = Type::getType(Types::DATETIME_IMMUTABLE);

        return array_map(static fn (array $row): ConversationSummary => new ConversationSummary(
            new ConversationId((string) $row['id']),
            null === $row['title'] ? null : (string) $row['title'],
            null === $row['first_question'] ? null : (string) $row['first_question'],
            $dates->convertToPHPValue($row['last_message_at'], $platform),
        ), $rows);
    }

    public function untitled(): iterable
    {
        $ids = $this->em->getConnection()->iterateColumn(
            <<<'SQL'
                SELECT c.id FROM conversation c
                WHERE c.title IS NULL
                  AND EXISTS (SELECT 1 FROM chat_message m WHERE m.conversation_id = c.id AND m.role = :assistant)
                ORDER BY c.created_at
                SQL,
            ['assistant' => Role::Assistant->value],
        );
        foreach ($ids as $id) {
            yield new ConversationId((string) $id);
        }
    }
}
