<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\AI;

use App\Infrastructure\AI\RcvPrompt;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class RcvPromptTest extends KernelTestCase
{
    public function testTheRealRulesAreReadyForThePrompt(): void
    {
        self::bootKernel();

        $content = self::getContainer()->get(RcvPrompt::class)->content();

        self::assertStringContainsString('{#rcv-18.2}', $content);
        self::assertStringContainsString('{#def-zone}', $content);
        self::assertStringContainsString('{#signal-ap}', $content);
        // appendices are retrieved later, never inlined: no appendix heading in the prompt
        self::assertStringNotContainsString('{#rcv-annexe-', $content);
        self::assertDoesNotMatchRegularExpression('/^> - \*\*Cas \d+\*\*/m', $content);
        // keep the prompt lean (~39k tokens today, ~3.6 chars per token)
        self::assertLessThan(180_000, \strlen($content));
    }
}
