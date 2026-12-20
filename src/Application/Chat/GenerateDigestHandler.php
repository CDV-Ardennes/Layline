<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Application\Chat\Message\GenerateDigest;
use App\Domain\Exception\ConversationException;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Service\DigestWriter;
use App\Domain\ValueObject\Id\ConversationId;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Writes the summary of a conversation for its PDF, and tells the page waiting for it. The summary is kept until a
 * new message makes it stale.
 *
 * A failure is not retried: the page shows it at once and the user asks again. A retry succeeding later would start
 * a download nobody waits for anymore.
 */
#[AsMessageHandler]
final class GenerateDigestHandler
{
    public function __construct(
        private readonly ConversationRepository $conversations,
        private readonly DigestWriter $writer,
        private readonly AnswerStream $stream,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(GenerateDigest $message): void
    {
        $id = new ConversationId($message->conversationId);
        try {
            $conversation = $this->conversations->get($id);
        } catch (ConversationException) {
            return; // deleted meanwhile
        }

        if ($conversation->hasFreshDigest()) {
            // asked twice, or redelivered: the summary is already written
            $this->stream->digest($id);

            return;
        }
        if (!$conversation->canBeDigested()) {
            // a question was asked meanwhile: its answer comes first
            $this->stream->digestFailed($id);

            return;
        }

        try {
            // read before the model writes: a message asked meanwhile makes the summary stale
            $upTo = $conversation->lastMessageAt;
            $conversation->digest($this->writer->write($conversation), $upTo);
            if (!$conversation->hasFreshDigest()) {
                throw new \UnexpectedValueException('The model wrote an empty summary.');
            }
            $this->conversations->save($conversation);
        } catch (\Throwable $e) {
            $this->logger->error('The summary of conversation {conversation} could not be written: {message}', [
                'conversation' => (string) $id,
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);
            $this->stream->digestFailed($id);

            return;
        }

        $this->stream->digest($id);
    }
}
