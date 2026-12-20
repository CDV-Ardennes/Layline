<?php
declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use League\CommonMark\Extension\CommonMark\Node\Inline\Strong;
use League\CommonMark\Extension\CommonMark\Renderer\Inline\StrongRenderer;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;

/**
 * Renders bold text, and highlights what is left to fill in or to choose, so it can't be published unnoticed.
 */
final readonly class ToDoRenderer implements NodeRendererInterface
{
    /** "[À COMPLÉTER : dates]", "[À CHOISIR : garder une seule des options ci-dessous]" (App\Domain\RaceDocument\Template) */
    public const string TO_DO = '/^\[À (?:COMPLÉTER|CHOISIR)\b/u';

    private StrongRenderer $strong;

    public function __construct()
    {
        $this->strong = new StrongRenderer();
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): \Stringable
    {
        \assert($node instanceof Strong);
        $html = $this->strong->render($node, $childRenderer);
        $text = '';
        foreach ($node->children() as $child) {
            $text .= $child instanceof Text ? $child->getLiteral() : '';
        }

        return preg_match(self::TO_DO, $text) ? new HtmlElement('mark', ['class' => 'to-do'], $html) : $html;
    }
}
