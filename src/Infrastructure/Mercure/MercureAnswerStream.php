<?php
declare(strict_types=1);

namespace App\Infrastructure\Mercure;

use App\Application\Chat\AnswerStream;
use App\Domain\Model\ChatMessage;
use App\Domain\ValueObject\Id\ConversationId;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Streams the answer of a conversation through the Mercure hub. The updates are private: only the owner of the
 * conversation holds a subscriber cookie for its topic (ChatController, templates/chat/index.html.twig).
 */
#[AsAlias(AnswerStream::class)]
final class MercureAnswerStream implements AnswerStream
{
    public function __construct(private readonly HubInterface $hub)
    {
    }

    public static function topic(ConversationId $conversationId): string
    {
        return \sprintf('conversations/%s', $conversationId);
    }

    public function delta(ConversationId $conversationId, string $text): void
    {
        $this->publish($conversationId, 'delta', ['text' => $text]);
    }

    public function progress(ConversationId $conversationId, string $label): void
    {
        $this->publish($conversationId, 'progress', ['label' => $label]);
    }

    public function done(ConversationId $conversationId, ChatMessage $answer): void
    {
        $this->publish($conversationId, 'done', ['id' => $answer->id->toRfc4122(), 'content' => $answer->content]);
    }

    public function error(ConversationId $conversationId): void
    {
        $this->publish($conversationId, 'error', ['message' => 'La réponse n’a pas pu être générée.']);
    }

    /**
     * @param array<string, string> $data
     */
    private function publish(ConversationId $conversationId, string $type, array $data): void
    {
        $this->hub->publish(new Update(self::topic($conversationId), json_encode($data, \JSON_THROW_ON_ERROR), private: true, type: $type));
    }
}
