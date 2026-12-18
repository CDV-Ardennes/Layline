<?php
declare(strict_types=1);

namespace App\Tests\Support;

use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Stands for Gotenberg in the tests of the PDF: it answers like the HTML route of its Chromium module, and keeps the
 * files the app sent (index.html, header.html, footer.html), so a test reads what Chromium would have printed.
 */
final class FakeGotenberg
{
    public const string PDF = "%PDF-1.7\n%fake\n";
    private const string BASE_URI = 'http://gotenberg.test';

    /** @var array<string, string> the files of the last conversion, by name */
    public private(set) array $files = [];

    /** @var list<string> the paths requested, in order */
    public private(set) array $requests = [];

    private ?int $failure = null;

    /**
     * Replaces the HTTP client of the Gotenberg bundle in the container of the test, before the first request.
     */
    public static function replace(ContainerInterface $container): self
    {
        if (!$container instanceof Container) {
            throw new \LogicException('The container of the test can\'t replace a service.');
        }
        $fake = new self();
        $container->set('gotenberg.client', new MockHttpClient($fake->answer(...), self::BASE_URI));

        return $fake;
    }

    /**
     * The next conversions fail: with this HTTP status, or with a network error when 0.
     */
    public function failWith(int $status): void
    {
        $this->failure = $status;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function answer(string $method, string $url, array $options): ResponseInterface
    {
        $path = (string) parse_url($url, \PHP_URL_PATH);
        $this->requests[] = $path;
        if ('/version' === $path) {
            return new MockResponse('8.40.0');
        }
        if ('POST' !== $method || '/forms/chromium/convert/html' !== $path) {
            return new MockResponse('Not found', ['http_code' => 404]);
        }
        if (0 === $this->failure) {
            return new MockResponse('', ['error' => 'Connection refused']);
        }
        if (null !== $this->failure) {
            return new MockResponse('Chromium failed', ['http_code' => $this->failure]);
        }

        $headers = self::headers($options);
        $this->files = self::files(self::body($options), $headers['content-type'] ?? '');
        $name = ($headers['gotenberg-output-filename'] ?? 'document').'.pdf';

        return new MockResponse(self::PDF, ['response_headers' => [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => \sprintf('attachment; filename="%s"', $name),
        ]]);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, string> lowercase name => value
     */
    private static function headers(array $options): array
    {
        $headers = [];
        foreach ((array) ($options['headers'] ?? []) as $line) {
            [$name, $value] = explode(':', (string) $line, 2) + [1 => ''];
            $headers[strtolower(trim($name))] = trim($value);
        }

        return $headers;
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function body(array $options): string
    {
        $body = $options['body'] ?? '';
        if ($body instanceof \Closure) {
            $content = '';
            while ('' !== $chunk = (string) $body(16_384)) {
                $content .= $chunk;
            }

            return $content;
        }

        return \is_string($body) ? $body : '';
    }

    /**
     * @return array<string, string>
     */
    private static function files(string $body, string $contentType): array
    {
        if (!preg_match('/boundary=([^;]+)/', $contentType, $m)) {
            return [];
        }
        $files = [];
        foreach (explode('--'.trim($m[1], '"'), $body) as $part) {
            [$head, $content] = explode("\r\n\r\n", $part, 2) + [1 => ''];
            if (preg_match('/filename="([^"]+)"/', $head, $name)) {
                $files[$name[1]] = substr($content, 0, -2); // the CRLF before the next boundary
            }
        }

        return $files;
    }
}
