<?php
declare(strict_types=1);

namespace App\Infrastructure\Media;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Turns the relative image references of the Markdown files of data/ ("signaux-de-course/x.jpeg",
 * "images/cas-002-1.png") into URLs of the media route, which serves them from the media storage.
 */
final class MediaUrls
{
    public function __construct(private readonly UrlGeneratorInterface $urls)
    {
    }

    /**
     * @param string $baseDirectory directory of the Markdown file, relative to data/ ("rcv-2025-2028", "livre-des-cas-ws-2025-2028/cas")
     */
    public function resolve(string $markdown, string $baseDirectory): string
    {
        return (string) preg_replace_callback(
            '/!\[([^\]]*)\]\(([^)\s]+)\)/',
            function (array $image) use ($baseDirectory): string {
                if (preg_match('#^(?:[a-z][a-z0-9+.-]*:|/)#i', $image[2])) {
                    return $image[0]; // already absolute: http(s), data:, /media/…
                }

                return \sprintf('![%s](%s)', $image[1], $this->url(self::normalize($baseDirectory.'/'.$image[2])));
            },
            $markdown,
        );
    }

    /**
     * @param string $path relative to data/ (also the key in the media storage)
     */
    public function url(string $path): string
    {
        return $this->urls->generate('media', ['path' => $path]);
    }

    private static function normalize(string $path): string
    {
        $parts = [];
        foreach (explode('/', $path) as $part) {
            match ($part) {
                '', '.' => null,
                '..' => array_pop($parts),
                default => $parts[] = $part,
            };
        }

        return implode('/', $parts);
    }
}
