<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\ConversationException;
use App\Domain\Model\ChatMessage;
use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationShare;
use App\Tests\Double\TestUsers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(ConversationShare::class)]
#[CoversClass(Conversation::class)]
final class ConversationShareTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testTheTokenIs32RandomBytesInBase64Url(): void
    {
        $conversation = self::answered();

        $share = new ConversationShare($conversation);

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $share->token);
        self::assertSame(32, \strlen((string) base64_decode(strtr($share->token, '-_', '+/'), true)));
        self::assertNotSame($share->token, new ConversationShare(self::answered())->token);
    }

    public function testAConversationWithoutAnswerCannotBeShared(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('What is rule 10?');

        $this->expectException(ConversationException::class);

        new ConversationShare($conversation);
    }

    public function testTheSnapshotStopsAtTheLastAnswerWhenShared(): void
    {
        $clock = self::mockTime('2026-12-18 09:00:00');
        $conversation = self::answered();
        $clock->sleep(60);
        $share = new ConversationShare($conversation);
        self::assertEquals(new \DateTimeImmutable('2026-12-18 09:00:00'), $share->sharedUntil);
        self::assertFalse($share->isBehind());

        // a question asked since, and its answer, stay private
        $clock->sleep(60);
        $conversation->ask('And rule 11?');
        self::assertFalse($share->isBehind(), 'a question still waiting for its answer is not shared');
        $clock->sleep(60);
        $conversation->answer('Windward keeps clear.');

        self::assertTrue($share->isBehind());
        self::assertSame(['What is rule 10?', 'Port gives way to starboard.'], self::contents($share->snapshot()));
    }

    public function testAQuestionWaitingForItsAnswerIsLeftOut(): void
    {
        $clock = self::mockTime('2026-12-18 09:00:00');
        $conversation = self::answered();
        $clock->sleep(60);
        $conversation->ask('And rule 11?');

        $share = new ConversationShare($conversation);

        self::assertSame(['What is rule 10?', 'Port gives way to starboard.'], self::contents($share->snapshot()));
    }

    public function testUpdatingKeepsTheLinkAndSharesTheNewAnswers(): void
    {
        $clock = self::mockTime('2026-12-18 09:00:00');
        $conversation = self::answered();
        $share = new ConversationShare($conversation);
        $token = $share->token;
        $clock->sleep(60);
        $conversation->ask('And rule 11?');
        $clock->sleep(60);
        $conversation->answer('Windward keeps clear.');

        $share->refresh();

        self::assertSame($token, $share->token);
        self::assertFalse($share->isBehind());
        self::assertEquals(new \DateTimeImmutable('2026-12-18 09:02:00'), $share->sharedUntil);
        self::assertEquals(new \DateTimeImmutable('2026-12-18 09:00:00'), $share->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-18 09:02:00'), $share->updatedAt);
        self::assertSame(['What is rule 10?', 'Port gives way to starboard.', 'And rule 11?', 'Windward keeps clear.'], self::contents($share->snapshot()));
    }

    public function testAShareExpires30DaysAfterItWasCreatedOrLastUpdated(): void
    {
        $clock = self::mockTime('2026-12-18 09:00:00');
        $share = new ConversationShare(self::answered());
        self::assertEquals(new \DateTimeImmutable('2027-01-17 09:00:00'), $share->expiresAt);

        $clock->sleep(30 * 86400 - 1);
        self::assertFalse($share->isExpired());
        $clock->sleep(1);
        self::assertTrue($share->isExpired());

        // updating an expired share brings the same link back for 30 days
        $token = $share->token;
        $share->refresh();
        self::assertFalse($share->isExpired());
        self::assertSame($token, $share->token);
        self::assertEquals(new \DateTimeImmutable('2027-02-16 09:00:00'), $share->expiresAt);
    }

    private static function answered(): Conversation
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('What is rule 10?');
        $conversation->answer('Port gives way to starboard.');

        return $conversation;
    }

    /**
     * @param list<ChatMessage> $messages
     *
     * @return list<string>
     */
    private static function contents(array $messages): array
    {
        return array_map(static fn (ChatMessage $m): string => $m->content, $messages);
    }
}
