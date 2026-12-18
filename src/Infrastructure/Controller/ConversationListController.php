<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Application\Chat\ConversationGroups;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * « Mes feuilles »: the drawer listing the user's conversations, and their deletion.
 */
final class ConversationListController extends AbstractController
{
    public const int PER_PAGE = 30;
    public const string DELETE_TOKEN = 'delete-conversation';

    public function __construct(
        private readonly ConversationRepository $conversations,
        private readonly ConversationGroups $groups,
        private readonly OwnedConversations $owned,
    ) {
    }

    /**
     * The drawer's list, as an HTML fragment: the drawer fetches it each time it opens.
     */
    #[Route('/conversations', name: 'conversation_list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user, #[MapQueryParameter(options: ['min_range' => 1])] int $page = 1): Response
    {
        // one more than a page: whether « Afficher plus » has something to show
        $summaries = $this->conversations->listByOwner($user, ($page - 1) * self::PER_PAGE, self::PER_PAGE + 1);
        $more = \count($summaries) > self::PER_PAGE;

        return $this->render('conversation/_list.html.twig', [
            'groups' => $this->groups->group(\array_slice($summaries, 0, self::PER_PAGE)),
            'page' => $page,
            'next' => $more ? $this->generateUrl('conversation_list', ['page' => $page + 1]) : null,
        ]);
    }

    /**
     * Deletes the conversation for good, with its messages. Someone else's conversation is not found, like in show.
     */
    #[Route('/conversations/{id}', name: 'conversation_delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    #[IsCsrfTokenValid(self::DELETE_TOKEN, tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function delete(string $id): Response
    {
        $this->conversations->remove($this->owned->get($id));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
