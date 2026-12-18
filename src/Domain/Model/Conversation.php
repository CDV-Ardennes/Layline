<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\ConversationException;
use App\Domain\ValueObject\Id\ConversationId;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToMany;
use Doctrine\ORM\Mapping\OrderBy;
use Doctrine\ORM\Mapping\Table;

#[Entity]
#[Table(name: 'conversation')]
class Conversation
{
    #[Id]
    #[Column(type: 'conversation_id')]
    public private(set) ConversationId $id;

    /** the person who asked: only them may read the conversation */
    #[ManyToOne]
    #[JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) User $owner;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    /** @var Collection<int, ChatMessage> */
    #[OneToMany(targetEntity: ChatMessage::class, mappedBy: 'conversation', cascade: ['persist'], orphanRemoval: true)]
    #[OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $messages;

    public function __construct(User $owner)
    {
        $this->id = ConversationId::create();
        $this->owner = $owner;
        $this->createdAt = new \DateTimeImmutable();
        $this->messages = new ArrayCollection();
    }

    public function ask(string $question): ChatMessage
    {
        $question = trim($question);
        if ('' === $question) {
            throw ConversationException::emptyQuestion();
        }

        // Asking again while an answer is pending is allowed: generating it may have failed for good,
        // and the next answer covers every question asked since the last one.
        return $this->append(Role::User, $question);
    }

    public function answer(string $content): ChatMessage
    {
        if (!$this->isAwaitingAnswer()) {
            throw ConversationException::nothingToAnswer();
        }

        return $this->append(Role::Assistant, $content);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->owner->id->value->equals($user->id->value);
    }

    public function isAwaitingAnswer(): bool
    {
        $last = $this->messages->last();

        return false !== $last && Role::User === $last->role;
    }

    /**
     * @return list<ChatMessage>
     */
    public function history(): array
    {
        return array_values($this->messages->toArray());
    }

    private function append(Role $role, string $content): ChatMessage
    {
        $message = new ChatMessage($this, $role, $content);
        $this->messages->add($message);

        return $message;
    }
}
