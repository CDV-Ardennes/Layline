<?php
declare(strict_types=1);

namespace App\Infrastructure\AI;

use App\Domain\Model\Conversation;
use App\Domain\Repository\ConversationRepository;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The conversation whose answer is being generated, for the tools that keep something in it: the courses
 * (tracer_parcours) and the drafted documents (generer_modele). Symfony AI passes nothing but their arguments to the
 * tools, so SymfonyAiAnswerGenerator opens the conversation here for the length of the answer.
 */
final class ConversationContext implements ResetInterface
{
    private ?Conversation $conversation = null;

    public function __construct(private readonly ConversationRepository $conversations)
    {
    }

    public function open(Conversation $conversation): void
    {
        $this->conversation = $conversation;
    }

    public function close(): void
    {
        $this->conversation = null;
    }

    public function conversation(): ?Conversation
    {
        return $this->conversation;
    }

    /**
     * Saves what a tool changed at once: a course diagram is shown while the answer is still streaming.
     */
    public function save(): void
    {
        if (null !== $this->conversation) {
            $this->conversations->save($this->conversation);
        }
    }

    public function reset(): void
    {
        $this->close();
    }
}
