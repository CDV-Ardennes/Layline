<?php
declare(strict_types=1);

namespace App\Infrastructure\Reference;

use League\CommonMark\Extension\CommonMark\Node\Inline\Emphasis;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Renders an italic defined term of the book (*zone*, *engagés*) as a link opening its definition.
 */
final readonly class DefinedTermRenderer implements NodeRendererInterface
{
    /**
     * @param string $current key of the reference shown: its own term does not link to itself
     */
    public function __construct(
        private DefinedTerms $terms,
        private UrlGeneratorInterface $urls,
        private string $current,
    ) {
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): HtmlElement
    {
        \assert($node instanceof Emphasis);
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
}
