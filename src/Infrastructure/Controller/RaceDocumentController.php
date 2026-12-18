<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Infrastructure\Pdf\RaceDocumentPdf;
use Psr\Log\LoggerInterface;
use Sensiolabs\GotenbergBundle\Exception\ClientException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * The PDF of the last notice of race or sailing instructions drafted from a template in a conversation, made from
 * what generer_modele produced, not from the copy the model wrote in its answer.
 */
final class RaceDocumentController extends AbstractController
{
    public const string ROUTE = 'race_document_pdf';

    public function __construct(
        private readonly OwnedConversations $conversations,
        private readonly RaceDocumentPdf $pdf,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route(
        '/conversations/{id}/documents/{template}.pdf',
        name: self::ROUTE,
        requirements: ['id' => Requirement::UUID, 'template' => '[a-z0-9]+(?:-[a-z0-9]+)*'],
        methods: ['GET'],
    )]
    public function __invoke(string $id, string $template): Response
    {
        $document = $this->conversations->get($id)->document($template) ?? throw $this->createNotFoundException(\sprintf('Document "%s" not found.', $template));

        try {
            return $this->pdf->download($document);
        } catch (ClientException $e) {
            // the chat shows the error and still offers the Markdown
            $this->logger->error('The PDF of {template} could not be made: {message}', ['template' => $template, 'message' => $e->getMessage(), 'exception' => $e]);

            return new Response('Le PDF n’a pas pu être produit.', Response::HTTP_SERVICE_UNAVAILABLE, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
        }
    }
}
