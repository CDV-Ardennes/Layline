<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\ConversationException;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\OneToOne;
use Doctrine\ORM\Mapping\Table;

use function Symfony\Component\Clock\now;

/**
 * The link that shows a conversation, read-only, to anyone who has it: a snapshot of the conversation up to its last
 * answer when it was shared. Messages are never edited, so the snapshot is a cut-off date, not a copy.
 *
 * A conversation has one link for its whole life, which can't be withdrawn: it stops 30 days after it was created or
 * last updated, or when the conversation is deleted (ON DELETE CASCADE). Updating it, even once expired, keeps the link.
 */
#[Entity]
#[Table(name: 'conversation_share')]
class ConversationShare
{
    /** how long a share lasts after it was created or last updated */
    public const string LIFETIME = '+30 days';

    /** 32 random bytes in base64url: long, random and impossible to guess */
    #[Id]
    #[Column(length: 43)]
    public private(set) string $token;

    #[OneToOne]
    #[JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    public private(set) Conversation $conversation;

    /** the date of the last message included: the answers written later stay private until the share is updated */
    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $sharedUntil;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $expiresAt;

    /**
     * @throws ConversationException when the conversation has no answer yet
     */
    public function __construct(Conversation $conversation)
    {
        $this->token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->conversation = $conversation;
        $this->createdAt = now();
        $this->refresh();
    }

    /**
     * Shares the conversation up to its last answer, for 30 more days. The link stays the same.
     *
     * @throws ConversationException when the conversation has no answer yet
     */
    public function refresh(): void
    {
        $this->sharedUntil = $this->conversation->lastAnswerAt() ?? throw ConversationException::nothingToShare();
        $this->updatedAt = now();
        $this->expiresAt = $this->updatedAt->modify(self::LIFETIME);
    }

    public function isExpired(): bool
    {
        return now() >= $this->expiresAt;
    }

    /**
     * Whether the conversation has answers the share doesn't show yet.
     */
    public function isBehind(): bool
    {
        return $this->conversation->lastAnswerAt() > $this->sharedUntil;
    }

    /**
     * The messages the link shows.
     *
     * @return list<ChatMessage>
     */
    public function snapshot(): array
    {
        return $this->conversation->historyUntil($this->sharedUntil);
    }
}
