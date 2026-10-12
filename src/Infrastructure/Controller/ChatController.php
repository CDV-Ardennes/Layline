<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Application\Chat\AskQuestion;
use App\Domain\Exception\ConversationException;
use App\Domain\Exception\ValueObjectException;
use App\Domain\Model\Conversation;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use App\Infrastructure\Mercure\MercureAnswerStream;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class ChatController extends AbstractController
{
    public function __construct(
        private readonly ConversationRepository $conversations,
        private readonly AskQuestion $askQuestion,
    ) {
    }

    #[Route('/', name: 'chat_new', methods: ['GET'])]
    public function new(): Response
    {
        return $this->render('chat/index.html.twig', ['conversation' => null]);
    }

    #[Route('/conversations/{id}', name: 'chat_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(string $id): Response
    {
        return $this->render('chat/index.html.twig', ['conversation' => $this->find($id)]);
    }

    #[Route('/conversations', name: 'chat_start', methods: ['POST'])]
    public function start(#[MapRequestPayload] AskQuestionInput $input): JsonResponse
    {
        return $this->ask(null, $input);
    }

    #[Route('/conversations/{id}/messages', name: 'chat_ask', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function continue(string $id, #[MapRequestPayload] AskQuestionInput $input): JsonResponse
    {
        return $this->ask($this->find($id)->id, $input);
    }

    private function ask(?ConversationId $conversationId, AskQuestionInput $input): JsonResponse
    {
        try {
            $message = ($this->askQuestion)($conversationId, $input->question);
        } catch (ConversationException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        $conversationId = $message->conversation->id;

        return $this->json([
            'conversation' => (string) $conversationId,
            'topic' => MercureAnswerStream::topic($conversationId),
            'url' => $this->generateUrl('chat_show', ['id' => (string) $conversationId]),
            'message' => ['id' => $message->id->toRfc4122(), 'content' => $message->content],
        ], Response::HTTP_ACCEPTED);
    }

    private function find(string $id): Conversation
    {
        try {
            return $this->conversations->get(new ConversationId($id));
        } catch (ValueObjectException|ConversationException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
    }
}
