<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Infrastructure\Reference\ReferenceMarkdown;
use App\Infrastructure\Reference\References;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The official text of the references cited by the answers, opened in a popover. Like the conversations, they need a
 * login (config/packages/security.yaml). The texts only change with a deploy: the browser keeps them.
 */
final class ReferenceController extends AbstractController
{
    private const int MAX_AGE = 3600;

    public function __construct(
        private readonly References $references,
        private readonly ReferenceMarkdown $markdown,
    ) {
    }

    #[Route('/references', name: 'reference_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->cached($request, new JsonResponse($this->references->index()));
    }

    #[Route('/references/{key}', name: 'reference_show', requirements: ['key' => '[^/]+'], methods: ['GET'])]
    public function show(Request $request, string $key): Response
    {
        $text = $this->references->show($key);
        if (null === $text) {
            throw $this->createNotFoundException(\sprintf('Unknown reference "%s".', $key));
        }

        return $this->cached($request, $this->render('reference/_show.html.twig', [
            'text' => $text,
            'leadIns' => array_map(fn (string $markdown): string => $this->markdown->html($markdown, $key), $text->leadIns),
            'blocks' => array_map(fn (array $block): array => ['html' => $this->markdown->html($block[0], $key), 'depth' => $block[1]], $text->blocks),
        ]));
    }

    private function cached(Request $request, Response $response): Response
    {
        $response->setPrivate();
        $response->setMaxAge(self::MAX_AGE);
        $response->setEtag(hash('xxh128', (string) $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
