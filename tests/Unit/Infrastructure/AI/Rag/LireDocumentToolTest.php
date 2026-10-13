<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI\Rag;

use App\Infrastructure\AI\Rag\DocumentCorpus;
use App\Infrastructure\AI\Rag\LireDocumentTool;
use App\Tests\Double\TestMediaUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LireDocumentTool::class)]
final class LireDocumentToolTest extends TestCase
{
    private LireDocumentTool $tool;

    protected function setUp(): void
    {
        $this->tool = new LireDocumentTool(new DocumentCorpus(DocumentCorpusTest::FIXTURES, TestMediaUrls::create()));
    }

    public function testReadingASectionGivesItsStandingAndWholeText(): void
    {
        $text = ($this->tool)('Manuel du juge F.4.9');

        self::assertStringStartsWith('Manuel du juge F.4.9 – Témoins · Manuel des juges internationaux 2025-2028 (Guide, 2026-01)', $text);
        self::assertStringContainsString('Paragraphe 1.', $text);
        self::assertStringContainsString('Paragraphe 20.', $text, 'a long section is never cut');
    }

    public function testASectionWithoutNumberIsNamedOnce(): void
    {
        self::assertStringStartsWith('Directives CCA – Départ sous pavillon noir · Directives de la Commission', ($this->tool)('directives cca pavillon noir'));
    }

    public function testAnOldDocumentShowsItsWarning(): void
    {
        self::assertStringContainsString("\nAvertissement : Texte de 2007", ($this->tool)('CC en course au large I'));
    }

    public function testADocumentListsItsSections(): void
    {
        $text = ($this->tool)('Manuel du juge');

        self::assertStringStartsWith('Manuel du juge – Manuel des juges internationaux 2025-2028 (Guide, 2026-01)', $text);
        self::assertStringContainsString("Sections :\n- Manuel du juge F – L’instruction\n- Manuel du juge I – Jugement sur l’eau", $text);
    }

    public function testAChapterGivesItsIntroductionAndSubSections(): void
    {
        $text = ($this->tool)('Manuel du juge F.4');

        self::assertStringContainsString("Sous-sections :\n- Manuel du juge F.4.8 – Vidéo\n- Manuel du juge F.4.9 – Témoins", $text);
    }

    public function testAnUnknownReferencePointsToTheSearch(): void
    {
        $text = ($this->tool)('Manuel du juge Z.9');

        self::assertStringContainsString('Aucune section ne correspond à « Manuel du juge Z.9 »', $text);
        self::assertStringContainsString('Directives CCA ; Manuel du juge', $text);
        self::assertStringContainsString('rechercher', $text);
    }
}
