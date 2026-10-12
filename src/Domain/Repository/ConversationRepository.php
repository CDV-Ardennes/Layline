<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\ConversationException;
use App\Domain\Model\Conversation;
use App\Domain\ValueObject\Id\ConversationId;

interface ConversationRepository
{
    /**
     * @throws ConversationException when the conversation does not exist
     */
    public function get(ConversationId $id): Conversation;

    public function save(Conversation $conversation): void;
}
