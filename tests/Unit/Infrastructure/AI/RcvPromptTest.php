<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI;

use App\Infrastructure\AI\RcvPrompt;
use App\Tests\Double\TestMediaUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(RcvPrompt::class)]
final class RcvPromptTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../../../Fixtures/rcv-md';

    public function testItConcatenatesTheCorePagesInOrderWithoutFrontMatter(): void
    {
        $content = new RcvPrompt(self::FIXTURES, new ArrayAdapter(), TestMediaUrls::create())->content();

        self::assertStringStartsWith('# Définitions {#rcv-definitions}', $content);
        self::assertLessThan(strpos($content, '# Chapitre 2'), strpos($content, '# Définitions'));
        self::assertStringNotContainsString('titre:', $content);
        self::assertStringNotContainsString('---', $content);
    }

    public function testItLeavesTheAppendicesOut(): void
    {
        $content = new RcvPrompt(self::FIXTURES, new ArrayAdapter(), TestMediaUrls::create())->content();

        self::assertStringNotContainsString('jamais dans le prompt', $content);
        self::assertStringContainsString('> [!annexe] [Annexe B]', $content);
    }

    public function testItReducesCaseCalloutsToTheirNumbers(): void
    {
        $content = new RcvPrompt(self::FIXTURES, new ArrayAdapter(), TestMediaUrls::create())->content();

        self::assertStringContainsString("> [!cas] Cas 59, 81\n", $content."\n");
        self::assertStringContainsString("> [!cas] Cas 2\n", $content);
        self::assertStringNotContainsString('Résumé du cas', $content);
    }

    public function testImagesPointToTheMediaRoute(): void
    {
        $content = new RcvPrompt(self::FIXTURES, new ArrayAdapter(), TestMediaUrls::create())->content();

        self::assertStringContainsString('![animation](/media/rcv-2025-2028/animations/0a1b2c.gif)', $content);
    }

    public function testItIsCached(): void
    {
        $cache = new ArrayAdapter();
        $prompt = new RcvPrompt(self::FIXTURES, $cache, TestMediaUrls::create());

        $first = $prompt->content();

        self::assertCount(1, $cache->getValues());
        self::assertSame($first, $prompt->content());
        self::assertCount(1, $cache->getValues());
    }

    public function testItFailsWithoutMarkdownFiles(): void
    {
        $this->expectException(\RuntimeException::class);

        new RcvPrompt(sys_get_temp_dir().'/no-rcv-here', new ArrayAdapter(), TestMediaUrls::create())->content();
    }
}
