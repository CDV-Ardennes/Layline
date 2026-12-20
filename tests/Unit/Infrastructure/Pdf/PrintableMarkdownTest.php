<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Pdf;

use App\Domain\RaceCourse\CoursePresets;
use App\Domain\RaceCourse\Shape;
use App\Infrastructure\Pdf\CourseImageRenderer;
use App\Infrastructure\Pdf\PrintableMarkdown;
use App\Infrastructure\Pdf\ToDoRenderer;
use App\Infrastructure\RaceCourse\CourseDiagram;
use App\Infrastructure\RaceCourse\CourseDiagramUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

#[CoversClass(PrintableMarkdown::class)]
#[CoversClass(CourseImageRenderer::class)]
#[CoversClass(ToDoRenderer::class)]
#[CoversClass(CourseDiagram::class)]
#[CoversClass(CourseDiagramUrls::class)]
final class PrintableMarkdownTest extends TestCase
{
    private const string CONVERSATION = '0196f8a2-3b4c-7d5e-8f60-718293a4b5c6';

    private PrintableMarkdown $markdown;

    protected function setUp(): void
    {
        $twig = new Environment(new FilesystemLoader(__DIR__.'/../../../../templates'), ['strict_variables' => true]);
        $this->markdown = new PrintableMarkdown(new CourseDiagram($twig));
    }

    public function testWhatIsLeftToFillInOrToChooseIsHighlighted(): void
    {
        $html = $this->markdown->html(<<<'MD'
            **4.3** Le score exclut les **[À COMPLÉTER : nombre]** plus mauvais scores.

            **[À CHOISIR : garder une seule des options ci-dessous]**
            MD, []);

        self::assertStringContainsString('<strong>4.3</strong> Le score exclut les <mark class="to-do"><strong>[À COMPLÉTER : nombre]</strong></mark> plus mauvais scores.', $html);
        self::assertStringContainsString('<mark class="to-do"><strong>[À CHOISIR : garder une seule des options ci-dessous]</strong></mark>', $html);
    }

    public function testTheCourseDiagramsOfTheDocumentAreInlined(): void
    {
        $l2 = CoursePresets::build(Shape::L, 2);

        $html = $this->markdown->html(\sprintf("![Parcours L2](/media/conversations/%s/parcours/l2.svg)\n\nOrdre de passage : %s.", self::CONVERSATION, $l2->roundingOrder()), ['l2' => $l2]);

        self::assertMatchesRegularExpression('#^<p><span class="course"><svg xmlns="http://www.w3.org/2000/svg"#', $html);
        self::assertStringContainsString('<title id="parcours-l2-title">Parcours L2</title>', $html);
        self::assertStringContainsString('>2t</text>', $html);
        self::assertStringContainsString('>Arrivée</text>', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testNoOtherImageIsLoaded(): void
    {
        $html = $this->markdown->html(\sprintf(
            "![a](/media/conversations/%s/parcours/w9.svg) ![b](/media/rcv-2025-2028/x.png) ![c](https://tracker.example/p.gif) ![d](file:///etc/passwd)\n\n<img src=\"https://tracker.example/p.gif\" onerror=\"alert(1)\">",
            self::CONVERSATION,
        ), ['l2' => CoursePresets::build(Shape::L, 2)]);

        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<svg', $html, 'a course the document does not have');
        self::assertStringContainsString('&lt;img src="https://tracker.example/p.gif"', $html, 'raw HTML is shown, not run');
    }

    public function testTablesAreRendered(): void
    {
        $html = $this->markdown->html("| Départ | Arrivée |\n|---|---|\n| orange | bleu |", []);

        self::assertStringContainsString('<th>Départ</th>', $html);
        self::assertStringContainsString('<td>bleu</td>', $html);
    }
}
