<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Application\Chat\Message\GenerateAnswer;
use App\Domain\Model\ChatMessage;
use App\Domain\Model\Conversation;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use Symfony\Component\Messenger\MessageBusInterface;

final class AskQuestion
{
    public function __construct(
        private readonly ConversationRepository $conversations,
        private readonly MessageBusInterface $bus,
    ) {
    }

    /**
     * Records the question, then lets a worker generate the answer.
     *
     * @param ConversationId|null $conversationId null to start a new conversation
     */
    public function __invoke(?ConversationId $conversationId, string $question): ChatMessage
    {
        $conversation = null === $conversationId ? new Conversation() : $this->conversations->get($conversationId);

        $message = $conversation->ask($question);
        $this->conversations->save($conversation);

        $this->bus->dispatch(new GenerateAnswer((string) $conversation->id));

        return $message;
    }
}
