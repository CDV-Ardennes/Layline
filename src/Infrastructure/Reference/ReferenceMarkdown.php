<?php
declare(strict_types=1);

namespace App\Infrastructure\Reference;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Emphasis;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The HTML of an official text shown in a popover. The defined terms the book sets in italics (*zone*, *engagés*)
 * open their definition.
 */
final readonly class ReferenceMarkdown
{
    public function __construct(
        private DefinedTerms $terms,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @param string $current key of the reference shown: its own term does not link to itself
     */
    public function html(string $markdown, string $current): string
    {
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 50,
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new TableExtension());
        $environment->addRenderer(Emphasis::class, new DefinedTermRenderer($this->terms, $this->urls, $current), 10);

        return trim((string) new MarkdownConverter($environment)->convert($markdown));
    }
}
