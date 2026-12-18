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

    /**
     * What the assistant is doing before its answer starts ("Analyse de la situation…", "Lecture du cas 81…").
     */
    public function progress(ConversationId $conversationId, string $label): void;

    public function done(ConversationId $conversationId, ChatMessage $answer): void;

    public function error(ConversationId $conversationId): void;

    /**
     * The title written for the conversation after its first answer.
     */
    public function title(ConversationId $conversationId, string $title): void;
}
