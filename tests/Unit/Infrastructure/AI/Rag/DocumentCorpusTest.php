<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI\Rag;

use App\Infrastructure\AI\Rag\DocumentCorpus;
use App\Infrastructure\AI\Rag\DocumentSection;
use App\Tests\Double\TestMediaUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentCorpus::class)]
#[CoversClass(DocumentSection::class)]
final class DocumentCorpusTest extends TestCase
{
    public const string FIXTURES = __DIR__.'/../../../../Fixtures/divers/md';

    private DocumentCorpus $corpus;

    protected function setUp(): void
    {
        $this->corpus = new DocumentCorpus(self::FIXTURES, TestMediaUrls::create());
    }

    public function testSectionsAreCitedByNumberOrByTitle(): void
    {
        self::assertSame(
            [
                'CC en course au large I',
                'Directives CCA – Départ sous pavillon noir', 'Directives CCA – Vérifier les classements',
                'Manuel du juge F', 'Manuel du juge F.4', 'Manuel du juge F.4.8', 'Manuel du juge F.4.9', 'Manuel du juge I',
            ],
            array_map(static fn (DocumentSection $section): string => $section->reference, $this->corpus->sections()),
        );
    }

    public function testASectionKnowsItsDocumentAndParents(): void
    {
        $section = $this->corpus->section('Manuel du juge F.4.8');

        self::assertNotNull($section);
        self::assertSame('manuel-du-juge', $section->document);
        self::assertSame('F.4.8', $section->number);
        self::assertSame('Vidéo', $section->title);
        self::assertSame(4, $section->level);
        self::assertSame('Manuel du juge F.4', $section->parent);
        self::assertSame(['F L’instruction', 'F.4 Conduite des instructions'], $section->breadcrumb);
        self::assertSame(['jury'], $section->roles);
        self::assertSame('Guide, 2026-01', $section->standing());
        self::assertNull($section->warning);
        self::assertStringStartsWith('#### F.4.8 Vidéo {#manuel-du-juge-F.4.8}', $section->markdown);
        self::assertStringNotContainsString('Paragraphe', $section->markdown, 'a section stops at the next anchored heading');
    }

    public function testImagesPointToTheMediaRoute(): void
    {
        self::assertStringContainsString(
            '![Positionnement au départ](/media/divers/images/manuel-du-juge/i10-depart.png)',
            $this->corpus->section('Manuel du juge F.4.8')?->markdown ?? '',
        );
    }

    public function testOldDocumentsCarryTheirWarning(): void
    {
        self::assertStringStartsWith('Texte de 2007', (string) $this->corpus->section('CC en course au large I')?->warning);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function looseReferences(): iterable
    {
        yield 'exact' => ['Manuel du juge F.4.8', 'Manuel du juge F.4.8'];
        yield 'paragraph sign and case' => ['manuel du juge §f.4.8', 'Manuel du juge F.4.8'];
        yield 'alias' => ['Manuel F.4.9', 'Manuel du juge F.4.9'];
        yield 'slug' => ['manuel-du-juge F', 'Manuel du juge F'];
        yield 'title without accents' => ['Directives CCA verifier les classements', 'Directives CCA – Vérifier les classements'];
        yield 'words of the title' => ['Directives CCA pavillon noir', 'Directives CCA – Départ sous pavillon noir'];
        yield 'roman number' => ['CC en course au large i', 'CC en course au large I'];
    }

    #[DataProvider('looseReferences')]
    public function testReferencesCanBeWrittenLoosely(string $written, string $reference): void
    {
        self::assertSame($reference, $this->corpus->section($written)?->reference);
    }

    public function testUnknownReferences(): void
    {
        self::assertNull($this->corpus->section('Manuel du juge Z.9'));
        self::assertNull($this->corpus->section('Livre inconnu F.4.8'));
        self::assertNull($this->corpus->section('Manuel du juge'), 'a document is not a section');
    }

    public function testChildrenOfADocumentAndOfASection(): void
    {
        $references = static fn (array $sections): array => array_map(static fn (DocumentSection $section): string => $section->reference, $sections);

        self::assertSame(['Manuel du juge F', 'Manuel du juge I'], $references($this->corpus->children('Manuel du juge')));
        self::assertSame(['Manuel du juge F.4.8', 'Manuel du juge F.4.9'], $references($this->corpus->children('Manuel du juge F.4')));
        self::assertSame([], $references($this->corpus->children('Manuel du juge F.4.8')));
    }

    public function testDocuments(): void
    {
        self::assertSame(
            ['cc-course-au-large' => 'CC en course au large', 'directives-cca' => 'Directives CCA', 'manuel-du-juge' => 'Manuel du juge'],
            $this->corpus->documents(),
        );
    }
}
