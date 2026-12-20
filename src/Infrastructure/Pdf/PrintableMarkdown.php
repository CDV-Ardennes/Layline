<?php
declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Domain\RaceCourse\Course;
use App\Infrastructure\RaceCourse\CourseDiagram;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Strong;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;

/**
 * The HTML of a drafted document, for its PDF. The Markdown holds what the organiser and the model wrote: raw HTML is
 * escaped, and no image is fetched. A course diagram is inlined from the courses of the document, any other image
 * is dropped, so Gotenberg loads nothing. What is left to fill in or to choose is highlighted, so it can't be
 * published unnoticed.
 *
 * The renderers are named classes, not anonymous ones: this class is preloaded in prod, and OPcache can't link an
 * anonymous class whose interface isn't preloaded. From the second request on, PHP then declares it without its
 * interface, and every PDF failed with a TypeError.
 */
final class PrintableMarkdown
{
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
        $environment->addRenderer(Image::class, new CourseImageRenderer($this->diagram, $courses), 10);
        $environment->addRenderer(Strong::class, new ToDoRenderer(), 10);

        return (string) new MarkdownConverter($environment)->convert($markdown);
    }
}
