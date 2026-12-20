<?php
declare(strict_types=1);

namespace App\Infrastructure\Reference;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Emphasis;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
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
        $environment->addRenderer(Emphasis::class, $this->emphasis($current), 10);

        return trim((string) new MarkdownConverter($environment)->convert($markdown));
    }

    private function emphasis(string $current): NodeRendererInterface
    {
        return new readonly class($this->terms, $this->urls, $current) implements NodeRendererInterface {
            public function __construct(private DefinedTerms $terms, private UrlGeneratorInterface $urls, private string $current)
            {
            }

            public function render(Node $node, ChildNodeRendererInterface $childRenderer): HtmlElement
            {
                $emphasis = new HtmlElement('em', [], $childRenderer->renderNodes($node->children()));
                $key = $this->terms->definition(self::text($node));
                if (null === $key || $key === $this->current) {
                    return $emphasis;
                }

                return new HtmlElement('a', [
                    'class' => 'term',
                    'href' => $this->urls->generate('reference_show', ['key' => $key]),
                    'data-reference' => $key,
                    'data-action' => 'reference#open',
                    'aria-haspopup' => 'dialog',
                ], $emphasis);
            }

            private static function text(Node $node): string
            {
                $text = '';
                foreach ($node->iterator() as $child) {
                    if ($child instanceof Text) {
                        $text .= $child->getLiteral();
                    }
                }

                return $text;
            }
        };
    }
}
