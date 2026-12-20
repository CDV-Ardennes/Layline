<?php
declare(strict_types=1);

namespace App\Infrastructure\Mercure;

use App\Application\Chat\AnswerStream;
use App\Domain\Model\ChatMessage;
use App\Domain\ValueObject\Id\ConversationId;
use App\Infrastructure\Controller\DigestController;
use App\Infrastructure\Controller\RaceDocumentController;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Streams the answer of a conversation through the Mercure hub. The updates are private: only the owner of the
 * conversation holds a subscriber cookie for its topic (ChatController, templates/chat/index.html.twig).
 */
#[AsAlias(AnswerStream::class)]
final class MercureAnswerStream implements AnswerStream
{
    public function __construct(
        private readonly HubInterface $hub,
        private readonly UrlGeneratorInterface $urls,
    ) {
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
        $this->publish($conversationId, 'done', [
            'id' => $answer->id->toRfc4122(),
            'content' => $answer->content,
            // the PDF of each document drafted for this answer
            'documents' => array_map(fn (string $template): string => $this->urls->generate(RaceDocumentController::ROUTE, ['id' => (string) $conversationId, 'template' => $template]), $answer->documents),
            // the question card the answer asks instead of answering: the page shows it, the composer waits
            'questions' => $answer->questions()?->toArray(),
        ]);
    }

    public function error(ConversationId $conversationId): void
    {
        $this->publish($conversationId, 'error', ['message' => 'La réponse n’a pas pu être générée.']);
    }

    public function title(ConversationId $conversationId, string $title): void
    {
        $this->publish($conversationId, 'title', ['title' => $title]);
    }

    public function digest(ConversationId $conversationId): void
    {
        $this->publish($conversationId, 'digest', ['url' => $this->urls->generate(DigestController::PDF_ROUTE, ['id' => (string) $conversationId])]);
    }

    public function digestFailed(ConversationId $conversationId): void
    {
        // not "error": the page takes it for a failed answer
        $this->publish($conversationId, 'digest-failed', ['message' => 'Le résumé n’a pas pu être rédigé.']);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function publish(ConversationId $conversationId, string $type, array $data): void
    {
        $this->hub->publish(new Update(self::topic($conversationId), json_encode($data, \JSON_THROW_ON_ERROR), private: true, type: $type));
    }
}
