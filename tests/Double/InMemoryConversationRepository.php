<?php
declare(strict_types=1);

namespace App\Tests\Double;

use App\Domain\Exception\ConversationException;
use App\Domain\Model\Conversation;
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
}
