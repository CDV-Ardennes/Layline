<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI\Rag;

use App\Tests\Double\TestMediaUrls;
use App\Infrastructure\AI\Rag\LireAnnexeTool;
use App\Infrastructure\AI\Rag\LireCasTool;
use App\Infrastructure\AI\Rag\RcvCorpus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LireCasTool::class)]
#[CoversClass(LireAnnexeTool::class)]
final class ReadToolsTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../../../../Fixtures/rag';

    private RcvCorpus $corpus;

    protected function setUp(): void
    {
        $this->corpus = new RcvCorpus(self::FIXTURES.'/cas', self::FIXTURES.'/md', TestMediaUrls::create());
    }

    public function testReadingACase(): void
    {
        $text = new LireCasTool($this->corpus)(81);

        self::assertStringContainsString('## Décision', $text);
        self::assertStringContainsString('cesse de s’appliquer', $text);
    }

    public function testReadingAMissingCase(): void
    {
        self::assertStringContainsString('n’existe pas', new LireCasTool($this->corpus)(16));
    }

    public function testReadingAnAppendixRule(): void
    {
        $text = new LireAnnexeTool($this->corpus)('C2.3');

        self::assertStringStartsWith("Annexe C – Règles de course match racing\n\n**C2.3**", $text);
    }

    public function testARestatedRcvRuleIsAlwaysGivenWhole(): void
    {
        $text = new LireAnnexeTool($this->corpus)('C 44.2');

        self::assertStringContainsString('### 44. Pénalités au moment d’un incident', $text);
        self::assertStringContainsString('**44.1** La règle 44.1 est modifiée', $text);
        self::assertStringContainsString('**44.2** Le tour comprend', $text);
    }

    public function testAnAppendixLetterListsItsRules(): void
    {
        $text = new LireAnnexeTool($this->corpus)('C');

        self::assertStringContainsString('Règles de l’annexe C : C1 ; C2 ; C 44.', $text);
    }

    public function testAnUnknownReferencePointsToTheSearch(): void
    {
        $text = new LireAnnexeTool($this->corpus)('Z9');

        self::assertStringContainsString('Aucune règle', $text);
        self::assertStringContainsString('rechercher', $text);
    }
}
