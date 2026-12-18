<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Application\Chat\Message\GenerateAnswer;
use App\Application\Chat\Message\GenerateTitle;
use App\Domain\Exception\ConversationException;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Service\AnswerChunk;
use App\Domain\Service\AnswerGenerator;
use App\Domain\Service\Lookup;
use App\Domain\Service\Questions;
use App\Domain\Service\Reasoning;
use App\Domain\ValueObject\Id\ConversationId;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler]
final class GenerateAnswerHandler
{
    /** Push buffered text at least this often, so the client sees progress without one publish per token. */
    private const float FLUSH_INTERVAL = 0.1;
    private const int FLUSH_SIZE = 50;

    public function __construct(
        private readonly ConversationRepository $conversations,
        private readonly AnswerGenerator $generator,
        private readonly AnswerStream $stream,
        private readonly ClockInterface $clock,
        private readonly MessageBusInterface $bus,
    ) {
    }

    public function __invoke(GenerateAnswer $message): void
    {
        $id = new ConversationId($message->conversationId);
        try {
            $conversation = $this->conversations->get($id);
        } catch (ConversationException) {
            return; // deleted while its answer was waiting
        }

        // Redelivered message whose answer was already saved
        if (!$conversation->isAwaitingAnswer()) {
            return;
        }

        $answer = '';
        $buffer = '';
        $questions = null;
        $lastFlush = $this->now();

        try {
            foreach ($this->generator->generate($conversation) as $event) {
                if ($event instanceof Lookup || $event instanceof Reasoning) {
                    $this->stream->progress($id, $event->label);
                    continue;
                }
                if ($event instanceof Questions) {
                    $questions = $event->set;
                    continue;
                }
                if (!$event instanceof AnswerChunk || '' === $event->text) {
                    continue; // reasoning models also stream empty text chunks
                }
                $answer .= $event->text;
                $buffer .= $event->text;

                if (\strlen($buffer) >= self::FLUSH_SIZE || $this->now() - $lastFlush >= self::FLUSH_INTERVAL) {
                    $this->stream->delta($id, $buffer);
                    $buffer = '';
                    $lastFlush = $this->now();
                }
            }

            if ('' !== $buffer) {
                $this->stream->delta($id, $buffer);
            }

            if (null !== $questions) {
                // the questions as text too: the model reads them in the history, with the answers that follow
                $answer = ltrim(rtrim($answer)."\n\n".$questions->asText());
            }
            $reply = $conversation->answer($answer, $questions);
            $this->conversations->save($conversation);
        } catch (\Throwable $e) {
            $this->stream->error($id);

            throw $e;
        }

        $this->stream->done($id, $reply);

        // the title is written from the first question and its answer, after the answer: it never delays it
        if (null === $conversation->title && $conversation->hasFirstAnswer()) {
            $this->bus->dispatch(new GenerateTitle((string) $id));
        }
    }

    private function now(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }
}
