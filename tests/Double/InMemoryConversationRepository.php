<?php
declare(strict_types=1);

namespace App\Tests\Double;

use App\Domain\Exception\ConversationException;
use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationSummary;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;

final class InMemoryConversationRepository implements ConversationRepository
{
    /** @var array<string, Conversation> */
    private array $conversations = [];

    public int $saves = 0;

    public function get(ConversationId $id): Conversation
    {
        return $this->conversations[(string) $id] ?? throw ConversationException::notFound($id);
    }

    public function save(Conversation $conversation): void
    {
        $this->conversations[(string) $conversation->id] = $conversation;
        ++$this->saves;
    }

    public function remove(Conversation $conversation): void
    {
        unset($this->conversations[(string) $conversation->id]);
    }

    public function listByOwner(User $owner, int $offset, int $limit): array
    {
        $owned = array_filter($this->conversations, static fn (Conversation $c): bool => $c->isOwnedBy($owner));
        usort($owned, static fn (Conversation $a, Conversation $b): int => [$b->lastMessageAt, (string) $b->id] <=> [$a->lastMessageAt, (string) $a->id]);

        return array_map(
            static fn (Conversation $c): ConversationSummary => new ConversationSummary($c->id, $c->title, $c->firstQuestion(), $c->lastMessageAt),
            \array_slice($owned, $offset, $limit),
        );
    }

    public function untitled(): iterable
    {
        foreach ($this->conversations as $conversation) {
            if (null === $conversation->title && !$conversation->isAwaitingAnswer() && null !== $conversation->firstQuestion()) {
                yield $conversation->id;
            }
        }
    }
}
