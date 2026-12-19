<?php
declare(strict_types=1);

namespace App\Infrastructure\AI;

use App\Domain\Service\TitleWriter;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Asks the titler agent (config/packages/ai.yaml, config/prompt/titler.md) for the title of a conversation.
 */
#[AsAlias(TitleWriter::class)]
final class SymfonyAiTitleWriter implements TitleWriter
{
    /** the beginning of a long answer is enough to name it, and keeps the call cheap */
    private const int ANSWER_LENGTH = 3000;

    public function __construct(
        #[Autowire(service: 'ai.agent.titler')]
        private readonly AgentInterface $agent,
    ) {
    }

    public function write(string $question, string $answer): string
    {
        if (mb_strlen($answer) > self::ANSWER_LENGTH) {
            $answer = mb_substr($answer, 0, self::ANSWER_LENGTH).'…';
        }

        $content = $this->agent
            ->call(new MessageBag(Message::ofUser(\sprintf("Première question :\n%s\n\nRéponse :\n%s", $question, $answer))))
            ->getContent();

        return \is_string($content) ? $content : '';
    }
}
