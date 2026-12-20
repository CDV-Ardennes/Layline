<?php
declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Domain\Model\Conversation;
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
 * Prints the summary of a conversation as an A4 PDF, with Gotenberg (headless Chromium): the conversation in the
 * header, its date and the moment the summary covers in the footer, and a warning that a model wrote it.
 */
final class DigestPdf
{
    public function __construct(
        private readonly GotenbergPdfInterface $gotenberg,
        private readonly PrintableMarkdown $markdown,
    ) {
    }

    /**
     * @throws ClientException Gotenberg can't be reached or fails: raised before the response starts
     */
    public function download(Conversation $conversation): StreamedResponse
    {
        try {
            $response = $this->generate($conversation)->stream();
        } catch (ClientException|HttpClientException $e) {
            // a refused connection also throws when the unread response is destroyed, out of the bundle's reach
            throw $e instanceof ClientException ? $e : new ClientException($e->getMessage(), 0, $e);
        }
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    private function generate(Conversation $conversation): GotenbergFileResult
    {
        $context = ['conversation' => $conversation, 'title' => self::title($conversation)];
        /** @var HtmlPdfBuilder $builder traced in dev and test, with the same methods */
        $builder = $this->gotenberg->html();
        $result = $builder
            // no course and no image: the summary is text only
            ->content('digest/pdf.html.twig', $context + ['body' => $this->markdown->html((string) $conversation->digest, [])])
            ->header('digest/header.html.twig', $context)
            ->footer('digest/footer.html.twig', $context)
            ->paperStandardSize(PaperSize::A4)
            ->margins(22, 20, 20, 20, Unit::Millimeters)
            ->printBackground()
            ->fileName(self::fileName($conversation), HeaderUtils::DISPOSITION_ATTACHMENT)
            ->generate();
        // reaches Gotenberg now: a failure becomes an error response, not a broken download
        $result->getStatusCode();

        return $result;
    }

    /**
     * « Résumé — Place à la marque, engagé à l’intérieur ».
     */
    public static function title(Conversation $conversation): string
    {
        $label = $conversation->label();

        return '' === $label ? 'Résumé' : 'Résumé — '.$label;
    }

    /**
     * "resume-place-a-la-marque-engage-a-l-interieur". Gotenberg adds ".pdf".
     */
    public static function fileName(Conversation $conversation): string
    {
        $slug = (new AsciiSlugger('fr'))->slug('Résumé '.$conversation->label())->lower()->toString();

        return rtrim(mb_substr($slug, 0, 80), '-');
    }
}
