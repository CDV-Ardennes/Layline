<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\ConversationException;
use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationSummary;
use App\Domain\Model\User;
use App\Domain\ValueObject\Id\ConversationId;

interface ConversationRepository
{
    /**
     * @throws ConversationException when the conversation does not exist
     */
    public function get(ConversationId $id): Conversation;

    public function save(Conversation $conversation): void;

    /**
     * Deletes the conversation for good, with its messages and its drafted documents.
     */
    public function remove(Conversation $conversation): void;

    /**
     * The owner's conversations, the most recently active first.
     *
     * @return list<ConversationSummary>
     */
    public function listByOwner(User $owner, int $offset, int $limit): array;

    /**
     * The conversations that have an answer but no title yet.
     *
     * @return iterable<ConversationId>
     */
    public function untitled(): iterable;
}
