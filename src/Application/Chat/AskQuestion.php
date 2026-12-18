<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Application\Chat\Message\GenerateAnswer;
use App\Domain\Exception\ConversationException;
use App\Domain\Model\ChatMessage;
use App\Domain\Model\Conversation;
use App\Domain\Model\User;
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
     * @param ConversationId|null $conversationId null to start a new conversation, owned by the asker
     *
     * @throws ConversationException when the conversation does not exist, or belongs to someone else
     */
    public function __invoke(?ConversationId $conversationId, string $question, User $asker): ChatMessage
    {
        if (null === $conversationId) {
            $conversation = new Conversation($asker);
        } else {
            $conversation = $this->conversations->get($conversationId);
            if (!$conversation->isOwnedBy($asker)) {
                // the same answer as a missing conversation: nobody learns that it exists
                throw ConversationException::notFound($conversationId);
            }
        }

        $message = $conversation->ask($question);
        $this->conversations->save($conversation);

        $this->bus->dispatch(new GenerateAnswer((string) $conversation->id));

        return $message;
    }
}
