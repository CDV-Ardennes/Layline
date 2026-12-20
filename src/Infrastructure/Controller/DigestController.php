<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Application\Chat\Message\GenerateDigest;
use App\Infrastructure\Pdf\DigestPdf;
use Psr\Log\LoggerInterface;
use Sensiolabs\GotenbergBundle\Exception\ClientException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * « Résumé de la feuille (PDF) »: the summary of a conversation, written by a model in the background, then printed.
 */
final class DigestController extends AbstractController
{
    public const string ROUTE = 'digest_request';
    public const string PDF_ROUTE = 'digest_pdf';

    public function __construct(
        private readonly OwnedConversations $conversations,
        private readonly MessageBusInterface $bus,
        private readonly DigestPdf $pdf,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Asks for the summary: its PDF at once when it covers the whole conversation, else written in the background,
     * and the page is told through Mercure (digest, digest-failed).
     */
    #[Route('/conversations/{id}/digest', name: self::ROUTE, requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function request(string $id): JsonResponse
    {
        $conversation = $this->conversations->get($id);
        if (!$conversation->canBeDigested()) {
            return $this->json(['message' => 'La feuille pourra être résumée une fois la réponse rédigée.'], Response::HTTP_CONFLICT);
        }
        if ($conversation->hasFreshDigest()) {
            return $this->json(['url' => $this->generateUrl(self::PDF_ROUTE, ['id' => $id])]);
        }

        $this->bus->dispatch(new GenerateDigest((string) $conversation->id));

        return $this->json([], Response::HTTP_ACCEPTED);
    }

    #[Route('/conversations/{id}/digest.pdf', name: self::PDF_ROUTE, requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function pdf(string $id): Response
    {
        $conversation = $this->conversations->get($id);
        if (null === $conversation->digest) {
            throw $this->createNotFoundException(\sprintf('Conversation "%s" has no summary.', $id));
        }

        try {
            return $this->pdf->download($conversation);
        } catch (ClientException $e) {
            // the page shows the error and offers to try again
            $this->logger->error('The PDF of the summary of {conversation} could not be made: {message}', ['conversation' => $id, 'message' => $e->getMessage(), 'exception' => $e]);

            return new Response('Le PDF n’a pas pu être produit.', Response::HTTP_SERVICE_UNAVAILABLE, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
        }
    }
}
