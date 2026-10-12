<?php
declare(strict_types=1);

namespace App\Infrastructure\AI;

use App\Domain\Model\Conversation;
use App\Domain\Model\Role;
use App\Domain\Service\AnswerGenerator;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Result\Stream\Delta\TextDelta;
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

        foreach ($this->agent->call($messages, ['stream' => true])->asStream() as $delta) {
            if ($delta instanceof TextDelta) {
                yield $delta->getText();
            }
        }
    }
}
