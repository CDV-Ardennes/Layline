<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Domain\Model\ChatMessage;
use App\Domain\ValueObject\Id\ConversationId;

/**
 * Pushes an answer being generated to the clients following the conversation.
 */
interface AnswerStream
{
    public function delta(ConversationId $conversationId, string $text): void;

    public function done(ConversationId $conversationId, ChatMessage $answer): void;

    public function error(ConversationId $conversationId): void;
}
