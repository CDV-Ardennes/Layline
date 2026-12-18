<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Application\Chat\Message\GenerateAnswer;
use App\Domain\Exception\ConversationException;
use App\Domain\Model\ChatMessage;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use Symfony\Component\Messenger\MessageBusInterface;

final class AnswerQuestions
{
    public function __construct(
        private readonly ConversationRepository $conversations,
        private readonly MessageBusInterface $bus,
    ) {
    }

    /**
     * Records the answers to the pending question card in one message, then lets a worker go on with the answer.
     *
     * @param list<string|null> $answers one per question of the card, null when left unanswered
     *
     * @throws ConversationException when the conversation does not exist or belongs to someone else, when no card is
     *                               pending, or when the answers don't match its questions
     */
    public function __invoke(ConversationId $conversationId, array $answers, bool $generateNow, User $asker): ChatMessage
    {
        $conversation = $this->conversations->get($conversationId);
        if (!$conversation->isOwnedBy($asker)) {
            // the same answer as a missing conversation: nobody learns that it exists
            throw ConversationException::notFound($conversationId);
        }

        $message = $conversation->answerQuestions($answers, $generateNow);
        $this->conversations->save($conversation);

        $this->bus->dispatch(new GenerateAnswer((string) $conversation->id));

        return $message;
    }
}
