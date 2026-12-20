<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Application\Chat\ShareConversation;
use App\Domain\Exception\ConversationException;
use App\Domain\Repository\ConversationShareRepository;
use App\Infrastructure\Reference\References;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * « Partager »: the owner shares a snapshot of a feuille by link, and anyone with the link reads it without a login.
 * A share can't be withdrawn: there is no DELETE, only the deletion of the feuille ends it before it expires.
 */
final class ShareController extends AbstractController
{
    public const string CSRF_TOKEN = 'share-conversation';
    public const string TOKEN = '[A-Za-z0-9_-]{43}';

    public function __construct(
        private readonly OwnedConversations $owned,
        private readonly ShareConversation $share,
        private readonly ConversationShareRepository $shares,
        private readonly References $references,
    ) {
    }

    /**
     * Creates the link of the feuille; a feuille already shared keeps its share as it is.
     */
    #[Route('/conversations/{id}/share', name: 'share_create', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid(self::CSRF_TOKEN, tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function create(string $id): JsonResponse
    {
        return $this->shared($id, false);
    }

    /**
     * « Mettre à jour le partage »: the same link shows the feuille up to its last answer, for 30 more days.
     */
    #[Route('/conversations/{id}/share', name: 'share_update', requirements: ['id' => Requirement::UUID], methods: ['PUT'])]
    #[IsCsrfTokenValid(self::CSRF_TOKEN, tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function update(string $id): JsonResponse
    {
        return $this->shared($id, true);
    }

    /**
     * The shared feuille, read-only. An unknown link, or the link of a deleted feuille, is not found (404); an expired
     * one is gone (410). Neither tells which feuille it was.
     */
    #[Route('/partage/{token}', name: 'share_show', requirements: ['token' => self::TOKEN], methods: ['GET'])]
    public function show(string $token): Response
    {
        $share = $this->shares->findByToken($token);
        if (null === $share || $share->isExpired()) {
            return self::private($this->render('share/unavailable.html.twig', response: new Response(status: null === $share ? Response::HTTP_NOT_FOUND : Response::HTTP_GONE)));
        }

        return self::private($this->render('share/show.html.twig', [
            'share' => $share,
            'conversation' => $share->conversation,
            'messages' => $share->snapshot(),
            // the references are highlighted without a login: opening them needs one, so they open nothing here
            'references' => $this->references->index(),
        ]));
    }

    private function shared(string $id, bool $update): JsonResponse
    {
        try {
            [$share, $created] = ($this->share)($this->owned->get($id), $update);
        } catch (ConversationException $e) {
            return $this->json(['message' => 'La feuille pourra être partagée une fois la réponse rédigée.'], Response::HTTP_CONFLICT);
        }

        // what « Partager » shows: the link, its expiry, and whether the feuille has answers it doesn't show yet
        return $this->json([
            'url' => $this->generateUrl('share_show', ['token' => $share->token], UrlGeneratorInterface::ABSOLUTE_URL),
            'expiresAt' => $share->expiresAt->format(\DATE_ATOM),
            'expired' => $share->isExpired(),
            'behind' => $share->isBehind(),
        ], $created ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    /**
     * Not indexed, not cached, and the link doesn't leak to the sites the page links to.
     */
    private static function private(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        // an expiry, an update or a deletion takes effect at once
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
