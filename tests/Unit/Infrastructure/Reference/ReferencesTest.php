<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Reference;

use App\Infrastructure\AI\Rag\DocumentCorpus;
use App\Infrastructure\AI\Rag\RcvCorpus;
use App\Infrastructure\Reference\DefinedTerms;
use App\Infrastructure\Reference\References;
use App\Infrastructure\Reference\ReferenceText;
use App\Infrastructure\Reference\RuleBook;
use App\Tests\Double\TestMediaUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(References::class)]
#[CoversClass(ReferenceText::class)]
final class ReferencesTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../../../Fixtures';

    private References $references;

    protected function setUp(): void
    {
        $this->references = self::create();
    }

    public static function create(): References
    {
        $media = TestMediaUrls::create();
        $book = new RuleBook(RuleBookTest::FIXTURES, $media);

        return new References(
            $book,
            new RcvCorpus(self::FIXTURES.'/rag/cas', self::FIXTURES.'/rag/md', $media),
            new DocumentCorpus(self::FIXTURES.'/divers/md', $media),
            new DefinedTerms($book),
        );
    }

    public function testTheIndexListsEveryKindOfReferenceWithItsCitation(): void
    {
        $references = $this->references->index()['references'];

        self::assertSame('RCV 18', $references['rcv-18']);
        self::assertSame('RCV 18.2(a)(1)', $references['rcv-18.2(a)(1)']);
        self::assertSame('Annexe P', $references['rcv-annexe-p']);
        self::assertSame('Annexe C2.3', $references['rcv-C2.3']);
        self::assertSame('Cas 2', $references['cas-2']);
        self::assertSame('Manuel du juge', $references['manuel-du-juge']);
        self::assertSame('Manuel du juge F.4.8', $references['manuel-du-juge-F.4.8']);
        self::assertSame('Zone', $references['def-zone']);
        self::assertArrayNotHasKey('rcv-99.9', $references);
        self::assertArrayNotHasKey('cas-999', $references);
    }

    public function testTheIndexNamesTheDocumentsAndTheDefinedTerms(): void
    {
        $index = $this->references->index();

        self::assertSame('manuel-du-juge', $index['documents']['manuel']);
        self::assertSame('manuel-du-juge', $index['documents']['manuel du juge']);
        self::assertSame('manuel-du-juge-F.4.8', $index['sections']['manuel-du-juge']['f.4.8']);
        self::assertSame('directives-cca-pavillon-noir', $index['sections']['directives-cca']['depart sous pavillon noir']);
        self::assertSame('def-zone', $index['terms']['zone']);
    }

    #[TestWith(['RCV 18.2(a)(1)', 'rcv-18.2(a)(1)'])]
    #[TestWith(['règle 18.2 (a) (1)', 'rcv-18.2(a)(1)'])]
    #[TestWith(['règle 18', 'rcv-18'])]
    #[TestWith(['RCV 10', 'rcv-10'])]
    #[TestWith(['Annexe C2.3', 'rcv-C2.3'])]
    #[TestWith(['annexe P', 'rcv-annexe-p'])]
    #[TestWith(['règle P2.1', 'rcv-P2.1'])]
    #[TestWith(['Cas 2', 'cas-2'])]
    #[TestWith(['cas 2', 'cas-2'])]
    #[TestWith(['Manuel du juge F.4.8', 'manuel-du-juge-F.4.8'])]
    #[TestWith(['manuel §F.4.8', 'manuel-du-juge-F.4.8'])]
    #[TestWith(['Manuel du juge', 'manuel-du-juge'])]
    #[TestWith(['Directives CCA – Départ sous pavillon noir', 'directives-cca-pavillon-noir'])]
    public function testItResolvesAReferenceWrittenLoosely(string $cited, string $key): void
    {
        self::assertSame($key, $this->references->resolve($cited));
    }

    #[TestWith(['RCV 99.9'])]
    #[TestWith(['RCV 18.2(f)'])]
    #[TestWith(['Cas 999'])]
    #[TestWith(['Annexe Z'])]
    #[TestWith(['Manuel du juge Z.9'])]
    #[TestWith(['Livre des cas'])]
    public function testAnInventedReferenceDoesNotResolve(string $cited): void
    {
        self::assertNull($this->references->resolve($cited));
        self::assertNull($this->references->show('rcv-99.9'));
    }

    public function testAParagraphShowsItsBreadcrumbItsLeadInAndNothingElseOfTheRule(): void
    {
        $text = $this->show('rcv-18.2(a)(1)');

        self::assertSame('RCV 18.2(a)(1)', $text->label);
        self::assertSame(['18 Place à la marque', '18.2 Donner la place à la marque'], $text->breadcrumb);
        self::assertSame(['(a) Quand le premier de deux bateaux atteint la *zone,*'], $text->leadIns);
        self::assertCount(1, $text->blocks);
        self::assertStringStartsWith('(1) si les bateaux sont *engagés*', $text->blocks[0][0]);
        self::assertSame([], $text->children);
    }

    public function testARuleWithSubRulesListsTheirTitles(): void
    {
        $text = $this->show('rcv-18');

        self::assertSame('Place à la marque', $text->title);
        self::assertSame([], $text->blocks);
        self::assertSame([
            ['key' => 'rcv-18.1', 'label' => '18.1 Quand la règle 18 s’applique'],
            ['key' => 'rcv-18.2', 'label' => '18.2 Donner la place à la marque'],
            ['key' => 'rcv-18.3', 'label' => '18.3 Virer de bord dans la zone'],
            ['key' => 'rcv-18.4', 'label' => '18.4 Empanner dans la zone'],
        ], $text->children);
    }

    public function testARuleWithoutSubRulesShowsItsText(): void
    {
        $text = $this->show('rcv-10');

        self::assertSame([], $text->children);
        self::assertSame([['Quand des bateaux sont sur des *bords* opposés, un bateau *bâbord* doit *se maintenir à l’écart* d’un bateau *tribord*.', 0]], $text->blocks);
    }

    public function testAnAppendixListsItsRules(): void
    {
        $text = $this->show('rcv-annexe-p');

        self::assertSame('Procédures spéciales pour la règle 42', $text->title);
        self::assertSame(['rcv-P1', 'rcv-P2', 'rcv-P3', 'rcv-P4'], array_column($text->children, 'key'));
    }

    public function testACaseShowsItsSummaryOnly(): void
    {
        $text = $this->show('cas-2');

        self::assertSame('Cas 2', $text->label);
        self::assertCount(1, $text->blocks);
        self::assertStringStartsWith('Un bateau en route libre derrière doit se maintenir à l’écart', $text->blocks[0][0]);
        self::assertStringNotContainsString('Règle 12', $text->blocks[0][0]);
    }

    public function testADocumentSectionShowsItsOwnTextOnly(): void
    {
        $text = $this->show('manuel-du-juge-F.4.8');

        self::assertSame('Manuel du juge F.4.8', $text->label);
        self::assertSame('Vidéo', $text->title);
        self::assertSame(['Manuel des juges internationaux 2025-2028', 'F L’instruction', 'F.4 Conduite des instructions'], $text->breadcrumb);
        self::assertCount(1, $text->blocks);
        self::assertStringNotContainsString('{#', $text->blocks[0][0]);
        self::assertStringNotContainsString('Témoins', $text->blocks[0][0]);
    }

    public function testADocumentSectionListsItsSubSections(): void
    {
        self::assertSame([
            ['key' => 'manuel-du-juge-F.4.8', 'label' => 'F.4.8 Vidéo'],
            ['key' => 'manuel-du-juge-F.4.9', 'label' => 'F.4.9 Témoins'],
        ], $this->show('manuel-du-juge-F.4')->children);
    }

    public function testADefinitionShowsItsText(): void
    {
        $text = $this->show('def-zone');

        self::assertSame('Zone', $text->label);
        self::assertStringStartsWith('L’espace autour d’une *marque*', $text->blocks[0][0]);
    }

    private function show(string $key): ReferenceText
    {
        $text = $this->references->show($key);
        self::assertNotNull($text, $key);

        return $text;
    }
}
