<?php
declare(strict_types=1);

namespace App\Infrastructure\AI;

use App\Infrastructure\Media\MediaUrls;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Builds the Racing Rules of Sailing text injected into the referee's system prompt.
 *
 * Only the core rules go into the prompt: the appendices (annexe-*.md) and the cases are left
 * to retrieval, case callouts are reduced to their numbers.
 */
final class RcvPrompt
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/data/rcv-2025-2028/md')]
        private readonly string $directory,
        private readonly CacheInterface $cache,
        private readonly MediaUrls $media,
        /** directory the image paths of the files are relative to, from data/ */
        #[Autowire('rcv-2025-2028')]
        private readonly string $mediaBase = 'rcv-2025-2028',
    ) {
    }

    public function content(): string
    {
        $files = $this->files();
        // the key changes with the files, so edits are picked up without clearing the cache
        $key = 'rcv_prompt_v2_'.md5(implode('|', array_map(static fn (string $file): string => $file.':'.filemtime($file), $files)));

        return $this->cache->get($key, fn (): string => $this->build($files));
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        $files = array_filter(
            glob($this->directory.'/*.md') ?: [],
            static fn (string $file): bool => !str_starts_with(basename($file), 'annexe-'),
        );
        if ([] === $files) {
            throw new \RuntimeException(\sprintf('No RCV Markdown file found in "%s".', $this->directory));
        }
        sort($files, \SORT_NATURAL);

        return $files;
    }

    /**
     * @param list<string> $files
     */
    private function build(array $files): string
    {
        $parts = [];
        foreach ($files as $file) {
            $markdown = (string) file_get_contents($file);
            $markdown = (string) preg_replace('/\A---\n.*?\n---\n/s', '', $markdown);
            // "> [!cas]" + one line per case with its summary -> "> [!cas] Cas 2, 14"
            $markdown = (string) preg_replace_callback(
                '/^> \[!cas\]\n((?:> - .*(?:\n|$))+)/m',
                static function (array $match): string {
                    preg_match_all('/\*\*Cas (\d+)\*\*/', $match[1], $numbers);

                    return '> [!cas] Cas '.implode(', ', $numbers[1])."\n";
                },
                $markdown,
            );
            $parts[] = trim($this->media->resolve($markdown, $this->mediaBase));
        }

        return implode("\n\n", $parts);
    }
}
