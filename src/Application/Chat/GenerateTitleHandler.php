<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Application\Chat\Message\GenerateTitle;
use App\Domain\Exception\ConversationException;
use App\Domain\Model\Role;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Service\TitleWriter;
use App\Domain\ValueObject\Id\ConversationId;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Gives a conversation its title once it has an answer. A failure leaves it untitled, showing its first question,
 * and Messenger retries.
 */
#[AsMessageHandler]
final class GenerateTitleHandler
{
    public function __construct(
        private readonly ConversationRepository $conversations,
        private readonly TitleWriter $writer,
        private readonly AnswerStream $stream,
    ) {
    }

    public function __invoke(GenerateTitle $message): void
    {
        $id = new ConversationId($message->conversationId);
        try {
            $conversation = $this->conversations->get($id);
        } catch (ConversationException) {
            return; // deleted meanwhile
        }
        if (null !== $conversation->title) {
            return; // redelivered, or titled by app:conversations:title
        }

        $history = $conversation->history();
        $question = $history[0] ?? null;
        $answer = null;
        foreach ($history as $entry) {
            if (Role::Assistant === $entry->role) {
                $answer = $entry;
                break;
            }
        }
        if (null === $question || null === $answer) {
            return; // not answered yet
        }

        $conversation->entitle($this->writer->write($question->content, $answer->content));
        $title = $conversation->title;
        if (null === $title) {
            return; // the model wrote nothing usable: the first question stays
        }
        $this->conversations->save($conversation);

        $this->stream->title($id, $title);
    }
}
