<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Serves the images of the RCV and of the case book from the media storage (private S3 bucket).
 */
final class MediaController extends AbstractController
{
    public function __construct(
        #[Target('media.storage')]
        private readonly FilesystemOperator $media,
    ) {
    }

    #[Route('/media/{path}', name: 'media', requirements: ['path' => '.+\.(?:png|jpe?g|gif|webp)'], methods: ['GET'])]
    public function __invoke(string $path): StreamedResponse
    {
        try {
            if (!$this->media->fileExists($path)) {
                throw $this->createNotFoundException();
            }
            $stream = $this->media->readStream($path);
            $type = $this->media->mimeType($path);
        } catch (FilesystemException $e) {
            throw new NotFoundHttpException('Media not found.', $e);
        }

        $response = new StreamedResponse(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, Response::HTTP_OK, ['Content-Type' => $type]);
        // file names are UUIDs: a given URL never changes content
        $response->setPublic();
        $response->setMaxAge(31_536_000);
        $response->setImmutable();

        return $response;
    }
}
