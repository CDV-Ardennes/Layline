<?php
declare(strict_types=1);

namespace App\Infrastructure\AI;

use App\Domain\Model\Conversation;
use App\Domain\Model\QuestionSet;
use App\Domain\Model\Role;
use App\Domain\Service\AnswerChunk;
use App\Domain\Service\AnswerEvent;
use App\Domain\Service\AnswerGenerator;
use App\Domain\Service\Lookup;
use App\Domain\Service\Questions;
use App\Domain\Service\Reasoning;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Agent\Execution\Update\Progress;
use Symfony\AI\Agent\Execution\Update\Result;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Result\ObjectResult;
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
        private readonly ConversationContext $context,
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

        // the tools run while the updates are read: the conversation stays open for them until the last one
        $this->context->open($conversation);
        try {
            yield from $this->updates($messages);
        } finally {
            $this->context->close();
        }
    }

    /**
     * @return iterable<AnswerEvent>
     */
    private function updates(MessageBag $messages): iterable
    {
        $lookups = 0;
        $writing = false;
        foreach ($this->agent->call($messages, ['stream' => true]) as $update) {
            if ($update instanceof Result) {
                // the turn ended on a question card (poser_questions, Questions\EndTurnOnQuestionsListener)
                $result = $update->getResult();
                if ($result instanceof ObjectResult && $result->getContent() instanceof QuestionSet) {
                    yield new Questions($result->getContent());
                }
                continue;
            }
            if (!$update instanceof Progress) {
                continue;
            }
            $payload = $update->getPayload();
            if ('model_request' === $update->getStage() && !$writing) {
                // the model reasons before writing, first on the question, then on what it has read
                yield new Reasoning(0 === $lookups ? 'Analyse de la situation…' : 'Analyse des textes consultés…');
            } elseif ('tool_call' === $update->getStage() && $payload instanceof ToolCall) {
                ++$lookups;
                yield new Lookup(self::label($payload));
            } elseif ('delta' === $update->getStage() && $payload instanceof TextDelta) {
                $writing = $writing || '' !== $payload->getText();
                yield new AnswerChunk($payload->getText());
            }
            // the reasoning itself (ThinkingDelta) is not shown
        }
    }

    private static function label(ToolCall $call): string
    {
        $arguments = $call->getArguments();

        return match ($call->getName()) {
            'lire_cas' => \sprintf('Lecture du cas %s…', $arguments['numero'] ?? ''),
            'lire_annexe' => \sprintf('Lecture de l’annexe %s…', $arguments['reference'] ?? ''),
            'lire_document' => \sprintf('Lecture de %s…', $arguments['reference'] ?? 'un document'),
            'temps_cible' => 'Calcul du temps de course…',
            'effet_courant' => 'Calcul de l’effet du courant…',
            'champs_modele' => \sprintf('Lecture du modèle %s…', $arguments['modele'] ?? ''),
            'generer_modele' => \sprintf('Rédaction à partir du modèle %s…', $arguments['modele'] ?? ''),
            'tracer_parcours' => \sprintf('Tracé du parcours %s…', $arguments['nom'] ?? ''),
            'poser_questions' => 'Préparation des questions…',
            'rechercher' => match ($arguments['type'] ?? null) {
                'cas' => 'Recherche dans le Livre des cas…',
                'annexe' => 'Recherche dans les annexes…',
                'document' => 'Recherche dans les documents de l’arbitrage…',
                default => 'Recherche dans les cas, les annexes et les documents…',
            },
            default => 'Recherche…',
        };
    }
}
