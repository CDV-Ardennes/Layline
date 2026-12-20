<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Application\Chat\AnswerQuestions;
use App\Application\Chat\AskQuestion;
use App\Domain\Exception\ConversationException;
use App\Domain\Model\ChatMessage;
use App\Domain\Model\Conversation;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationShareRepository;
use App\Domain\ValueObject\Id\ConversationId;
use App\Infrastructure\Mercure\MercureAnswerStream;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Mercure\Authorization;
use Symfony\Component\Mercure\Jwt\Grant;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class ChatController extends AbstractController
{
    public function __construct(
        private readonly OwnedConversations $owned,
        private readonly AskQuestion $askQuestion,
        private readonly AnswerQuestions $answerQuestions,
        private readonly Authorization $mercure,
        private readonly ConversationShareRepository $shares,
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
        $conversation = $this->find($id);

        return $this->render('chat/index.html.twig', [
            'conversation' => $conversation,
            // « Partager » shows the link of the feuille once it has one
            'share' => $this->shares->findByConversation($conversation),
        ]);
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

    #[Route('/conversations/{id}/answers', name: 'chat_answer', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function answer(string $id, #[MapRequestPayload] AnswerQuestionsInput $input, #[CurrentUser] User $user): JsonResponse
    {
        try {
            $message = ($this->answerQuestions)($this->find($id)->id, array_values($input->answers), $input->generateNow, $user);
        } catch (ConversationException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        return $this->accepted($message);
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
            // the recap of a question card, question → answer
            'message' => ['id' => $message->id->toRfc4122(), 'content' => $message->content, 'answers' => $message->answers],
        ], Response::HTTP_ACCEPTED);
    }

    private function find(string $id): Conversation
    {
        return $this->owned->get($id);
    }
}
