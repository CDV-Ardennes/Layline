<?php
declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Domain\RaceCourse\Course;
use App\Infrastructure\RaceCourse\CourseDiagram;
use App\Infrastructure\RaceCourse\CourseDiagramUrls;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;

/**
 * Inlines a course diagram of the document in place of its image. Any other image is dropped, so Gotenberg loads
 * nothing.
 */
final readonly class CourseImageRenderer implements NodeRendererInterface
{
    /**
     * @param array<string, Course> $courses the courses of the document, by slug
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
}
