<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Application\Chat\AskQuestion;
use App\Domain\Exception\ConversationException;
use App\Domain\Exception\ValueObjectException;
use App\Domain\Model\ChatMessage;
use App\Domain\Model\Conversation;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use App\Infrastructure\Mercure\MercureAnswerStream;
use App\Infrastructure\Security\ConversationVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Mercure\Authorization;
use Symfony\Component\Mercure\Jwt\Grant;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class ChatController extends AbstractController
{
    public function __construct(
        private readonly ConversationRepository $conversations,
        private readonly AskQuestion $askQuestion,
        private readonly Authorization $mercure,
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
    public function start(Request $request, #[MapRequestPayload] AskQuestionInput $input, #[CurrentUser] User $user): JsonResponse
    {
        $message = $this->ask(null, $input, $user);
        // the updates of a conversation are private: the browser subscribes to the new topic with this cookie
        $topic = MercureAnswerStream::topic($message->conversation->id);
        $this->mercure->setCookie($request, [new Grant([Grant::ACTION_SUBSCRIBE], [$topic])]);

        return $this->accepted($message);
    }

    #[Route('/conversations/{id}/messages', name: 'chat_ask', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function continue(string $id, #[MapRequestPayload] AskQuestionInput $input, #[CurrentUser] User $user): JsonResponse
    {
        return $this->accepted($this->ask($this->find($id)->id, $input, $user));
    }

    private function ask(?ConversationId $conversationId, AskQuestionInput $input, User $user): ChatMessage
    {
        try {
            return ($this->askQuestion)($conversationId, $input->question, $user);
        } catch (ConversationException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }
    }

    private function accepted(ChatMessage $message): JsonResponse
    {
        $conversationId = $message->conversation->id;

        return $this->json([
            'conversation' => (string) $conversationId,
            'topic' => MercureAnswerStream::topic($conversationId),
            'url' => $this->generateUrl('chat_show', ['id' => (string) $conversationId]),
            'message' => ['id' => $message->id->toRfc4122(), 'content' => $message->content],
        ], Response::HTTP_ACCEPTED);
    }

    /**
     * Someone else's conversation is not found either: nobody learns that it exists.
     */
    private function find(string $id): Conversation
    {
        try {
            $conversation = $this->conversations->get(new ConversationId($id));
        } catch (ValueObjectException|ConversationException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
        if (!$this->isGranted(ConversationVoter::ACCESS, $conversation)) {
            throw new NotFoundHttpException(\sprintf('Conversation "%s" not found.', $id));
        }

        return $conversation;
    }
}
