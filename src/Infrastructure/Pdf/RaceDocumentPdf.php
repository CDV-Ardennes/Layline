<?php
declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Domain\Model\DraftedDocument;
use Sensiolabs\GotenbergBundle\Builder\Pdf\HtmlPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Result\GotenbergFileResult;
use Sensiolabs\GotenbergBundle\Enumeration\PaperSize;
use Sensiolabs\GotenbergBundle\Enumeration\Unit;
use Sensiolabs\GotenbergBundle\Exception\ClientException;
use Sensiolabs\GotenbergBundle\GotenbergPdfInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

/**
 * Prints a drafted notice of race or sailing instructions as an A4 PDF, with Gotenberg (headless Chromium). The
 * document is the organiser's: neutral print styles, the event and the document type in the header, the version and
 * the page number in the footer.
 */
final class RaceDocumentPdf
{
    public function __construct(
        private readonly GotenbergPdfInterface $gotenberg,
        private readonly PrintableMarkdown $markdown,
    ) {
    }

    /**
     * @throws ClientException Gotenberg can't be reached or fails: raised before the response starts
     */
    public function download(DraftedDocument $document): StreamedResponse
    {
        try {
            $response = $this->generate($document)->stream();
        } catch (ClientException|HttpClientException $e) {
            // a refused connection also throws when the unread response is destroyed, out of the bundle's reach
            throw $e instanceof ClientException ? $e : new ClientException($e->getMessage(), 0, $e);
        }
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    private function generate(DraftedDocument $document): GotenbergFileResult
    {
        $context = ['document' => $document, 'title' => self::title($document)];
        /** @var HtmlPdfBuilder $builder traced in dev and test, with the same methods */
        $builder = $this->gotenberg->html();
        $result = $builder
            ->content('race_document/pdf.html.twig', $context + ['body' => $this->markdown->html($document->markdown, $document->courses())])
            ->header('race_document/header.html.twig', $context)
            ->footer('race_document/footer.html.twig', $context)
            ->paperStandardSize(PaperSize::A4)
            ->margins(22, 20, 20, 20, Unit::Millimeters)
            ->printBackground()
            ->fileName(self::fileName($document), HeaderUtils::DISPOSITION_ATTACHMENT)
            ->generate();
        // reaches Gotenberg now: a failure becomes an error response, not a broken download
        $result->getStatusCode();

        return $result;
    }

    /**
     * « Coupe de printemps — Instructions de course », or the document type alone.
     */
    public static function title(DraftedDocument $document): string
    {
        return null === $document->event ? $document->type : $document->event.' — '.$document->type;
    }

    /**
     * "ic-coupe-de-printemps", "ac-type-vl" when the event has no name yet. Gotenberg adds ".pdf".
     */
    public static function fileName(DraftedDocument $document): string
    {
        $prefix = explode('-', $document->template)[0];
        $name = null === $document->event ? $document->template : $prefix.'-'.$document->event;

        return mb_substr((new AsciiSlugger('fr'))->slug($name)->lower()->toString(), 0, 80);
    }
}
