<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Domain\Model\Conversation;
use App\Domain\Repository\ConversationShareRepository;
use App\Infrastructure\RaceCourse\CourseDiagram;
use App\Infrastructure\RaceCourse\CourseDiagramUrls;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * The diagram of a course drawn in a conversation (tracer_parcours), shown in the answers. Under /media/, the only
 * images the chat shows, but private: only the owner of the conversation gets it, or anyone with the link of its share
 * (?share=…), for the diagrams of that feuille only.
 */
final class CourseDiagramController extends AbstractController
{
    public function __construct(
        private readonly OwnedConversations $conversations,
        private readonly CourseDiagram $diagram,
        private readonly ConversationShareRepository $shares,
    ) {
    }

    #[Route(
        '/media/conversations/{id}/parcours/{slug}.svg',
        name: CourseDiagramUrls::ROUTE,
        requirements: ['id' => Requirement::UUID, 'slug' => CourseDiagramUrls::SLUG],
        methods: ['GET'],
    )]
    public function __invoke(Request $request, string $id, string $slug, #[MapQueryParameter] ?string $share = null): Response
    {
        $conversation = null === $share ? $this->conversations->get($id) : $this->shared($id, $share);
        $course = $conversation->course($slug) ?? throw $this->createNotFoundException(\sprintf('Course "%s" not found.', $slug));

        $response = new Response($this->diagram->svg($course), Response::HTTP_OK, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            // opened on its own, the SVG runs nothing and loads nothing
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
            'X-Content-Type-Options' => 'nosniff',
        ]);
        // a course drawn again under the same name changes the diagram of the same URL
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-cache');
        $response->setEtag(hash('xxh128', (string) $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }

    /**
     * The conversation of a live share, when it is the one of the URL: a share opens the diagrams of its feuille only.
     */
    private function shared(string $id, string $token): Conversation
    {
        $share = $this->shares->findByToken($token);
        if (null === $share || $share->isExpired() || (string) $share->conversation->id !== $id) {
            throw $this->createNotFoundException(\sprintf('Conversation "%s" not found.', $id));
        }

        return $share->conversation;
    }
}
