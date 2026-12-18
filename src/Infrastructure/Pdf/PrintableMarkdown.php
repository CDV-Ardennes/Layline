<?php
declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Domain\RaceCourse\Course;
use App\Infrastructure\RaceCourse\CourseDiagram;
use App\Infrastructure\RaceCourse\CourseDiagramUrls;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Strong;
use League\CommonMark\Extension\CommonMark\Renderer\Inline\StrongRenderer;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;

/**
 * The HTML of a drafted document, for its PDF. The Markdown holds what the organiser and the model wrote: raw HTML is
 * escaped, and no image is fetched. A course diagram is inlined from the courses of the document, any other image
 * is dropped, so Gotenberg loads nothing. What is left to fill in or to choose is highlighted, so it can't be
 * published unnoticed.
 */
final class PrintableMarkdown
{
    /** "[À COMPLÉTER : dates]", "[À CHOISIR : garder une seule des options ci-dessous]" (App\Domain\RaceDocument\Template) */
    public const string TO_DO = '/^\[À (?:COMPLÉTER|CHOISIR)\b/u';

    public function __construct(private readonly CourseDiagram $diagram)
    {
    }

    /**
     * @param array<string, Course> $courses the courses of the document, by slug
     */
    public function html(string $markdown, array $courses): string
    {
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 50,
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new TableExtension());
        $environment->addRenderer(Image::class, $this->images($courses), 10);
        $environment->addRenderer(Strong::class, self::strong(), 10);

        return (string) new MarkdownConverter($environment)->convert($markdown);
    }

    /**
     * @param array<string, Course> $courses
     */
    private function images(array $courses): NodeRendererInterface
    {
        return new readonly class($this->diagram, $courses) implements NodeRendererInterface {
            /**
             * @param array<string, Course> $courses
             */
            public function __construct(private CourseDiagram $diagram, private array $courses)
            {
            }

            public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
            {
                \assert($node instanceof Image);
                $course = $this->courses[CourseDiagramUrls::slug($node->getUrl()) ?? ''] ?? null;

                return null === $course ? '' : (string) new HtmlElement('span', ['class' => 'course'], $this->diagram->svg($course));
            }
        };
    }

    private static function strong(): NodeRendererInterface
    {
        return new readonly class(new StrongRenderer()) implements NodeRendererInterface {
            public function __construct(private StrongRenderer $strong)
            {
            }

            public function render(Node $node, ChildNodeRendererInterface $childRenderer): \Stringable
            {
                \assert($node instanceof Strong);
                $html = $this->strong->render($node, $childRenderer);
                $text = '';
                foreach ($node->children() as $child) {
                    $text .= $child instanceof Text ? $child->getLiteral() : '';
                }

                return preg_match(PrintableMarkdown::TO_DO, $text) ? new HtmlElement('mark', ['class' => 'to-do'], $html) : $html;
            }
        };
    }
}
