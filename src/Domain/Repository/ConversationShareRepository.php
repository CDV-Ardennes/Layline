<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationShare;

interface ConversationShareRepository
{
    /**
     * The share of a link, expired or not; null when the link is unknown, or its conversation was deleted.
     */
    public function findByToken(string $token): ?ConversationShare;

    public function findByConversation(Conversation $conversation): ?ConversationShare;

    public function save(ConversationShare $share): void;
}
