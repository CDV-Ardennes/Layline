<?php
declare(strict_types=1);

namespace App\Infrastructure\AI;

use App\Domain\Model\Conversation;
use App\Domain\Model\Role;
use App\Domain\Service\AnswerChunk;
use App\Domain\Service\AnswerGenerator;
use App\Domain\Service\Lookup;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Agent\Execution\Update\Progress;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Result\Stream\Delta\TextDelta;
use Symfony\AI\Platform\Result\ToolCall;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsAlias(AnswerGenerator::class)]
final class SymfonyAiAnswerGenerator implements AnswerGenerator
{
    public function __construct(
        #[Autowire(service: 'ai.agent.referee')]
        private readonly AgentInterface $agent,
    ) {
    }

    public function generate(Conversation $conversation): iterable
    {
        $messages = new MessageBag();
        foreach ($conversation->history() as $message) {
            $messages->add(match ($message->role) {
                Role::User => Message::ofUser($message->content),
                Role::Assistant => Message::ofAssistant($message->content),
            });
        }

        foreach ($this->agent->call($messages, ['stream' => true]) as $update) {
            if (!$update instanceof Progress) {
                continue;
            }
            $payload = $update->getPayload();
            if ('delta' === $update->getStage() && $payload instanceof TextDelta) {
                yield new AnswerChunk($payload->getText());
            } elseif ('tool_call' === $update->getStage() && $payload instanceof ToolCall) {
                yield new Lookup(self::label($payload));
            }
            // reasoning (ThinkingDelta) and model requests are not shown
        }
    }

    private static function label(ToolCall $call): string
    {
        $arguments = $call->getArguments();

        return match ($call->getName()) {
            'lire_cas' => \sprintf('Lecture du cas %s…', $arguments['numero'] ?? ''),
            'lire_annexe' => \sprintf('Lecture de l’annexe %s…', $arguments['reference'] ?? ''),
            'rechercher' => match ($arguments['type'] ?? null) {
                'cas' => 'Recherche dans le Livre des cas…',
                'annexe' => 'Recherche dans les annexes…',
                default => 'Recherche dans le Livre des cas et les annexes…',
            },
            default => 'Recherche…',
        };
    }
}
