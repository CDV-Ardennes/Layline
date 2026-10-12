<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI;

use App\Domain\Model\Conversation;
use App\Infrastructure\AI\SymfonyAiAnswerGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Agent\Agent;
use Symfony\AI\Platform\Message\AssistantMessage;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\UserMessage;
use Symfony\AI\Platform\Model;
use Symfony\AI\Platform\Result\Stream\Delta\TextDelta;
use Symfony\AI\Platform\Result\Stream\Delta\ThinkingDelta;
use Symfony\AI\Platform\Result\StreamResult;
use Symfony\AI\Platform\Test\InMemoryPlatform;

#[CoversClass(SymfonyAiAnswerGenerator::class)]
final class SymfonyAiAnswerGeneratorTest extends TestCase
{
    public function testItStreamsTheTextOfTheAnswerToTheWholeHistory(): void
    {
        $input = null;
        $platform = new InMemoryPlatform(static function (Model $model, array|string|object $messages, array $options) use (&$input): StreamResult {
            $input = $messages;

            return new StreamResult((static function (): \Generator {
                yield new ThinkingDelta('Rule 11 is about…');
                yield new TextDelta('Windward boat ');
                yield new TextDelta('keeps clear.');
            })());
        });

        $conversation = new Conversation();
        $conversation->ask('What is rule 10?');
        $conversation->answer('Port gives way to starboard.');
        $conversation->ask('And rule 11?');

        $chunks = [...new SymfonyAiAnswerGenerator(new Agent($platform, 'mistral-small-latest'))->generate($conversation)];

        self::assertSame(['Windward boat ', 'keeps clear.'], $chunks);

        self::assertInstanceOf(MessageBag::class, $input);
        $messages = $input->getMessages();
        self::assertCount(3, $messages);
        self::assertInstanceOf(UserMessage::class, $messages[0]);
        self::assertInstanceOf(AssistantMessage::class, $messages[1]);
        self::assertSame('Port gives way to starboard.', $messages[1]->asText());
        self::assertInstanceOf(UserMessage::class, $messages[2]);
    }
}
