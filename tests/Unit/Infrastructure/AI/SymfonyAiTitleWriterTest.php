<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI;

use App\Infrastructure\AI\SymfonyAiTitleWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Agent\MockAgent;

#[CoversClass(SymfonyAiTitleWriter::class)]
final class SymfonyAiTitleWriterTest extends TestCase
{
    public function testTheModelReadsTheFirstQuestionAndItsAnswer(): void
    {
        $agent = new MockAgent([
            "Première question :\nRule 18?\n\nRéponse :\nMark-room." => 'Place à la marque',
        ]);

        self::assertSame('Place à la marque', new SymfonyAiTitleWriter($agent)->write('Rule 18?', 'Mark-room.'));
        self::assertSame(1, $agent->getCallCount());
    }

    public function testALongAnswerIsCut(): void
    {
        // MockAgent answers only the exact input: the first 3000 characters of the answer
        $agent = new MockAgent([
            "Première question :\nIC ?\n\nRéponse :\n".str_repeat('a', 3000).'…' => 'IC régate 5C',
        ]);

        self::assertSame('IC régate 5C', new SymfonyAiTitleWriter($agent)->write('IC ?', str_repeat('a', 5000)));
    }
}
