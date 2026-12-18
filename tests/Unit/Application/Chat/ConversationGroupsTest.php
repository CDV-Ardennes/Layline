<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Chat;

use App\Application\Chat\ConversationGroups;
use App\Domain\Model\ConversationSummary;
use App\Domain\ValueObject\Id\ConversationId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ConversationGroups::class)]
final class ConversationGroupsTest extends TestCase
{
    public function testTheConversationsAreGroupedByTheDayOfTheirLastMessageInParis(): void
    {
        // 00:30 in Paris on 18 December, still 17 December in UTC
        $groups = new ConversationGroups(new MockClock('2026-12-17 23:30:00', 'UTC'));

        $result = $groups->group([
            $this->summary('today', '2026-12-17 23:10:00'),
            $this->summary('yesterday late', '2026-12-17 22:50:00'),
            $this->summary('yesterday', '2026-12-17 08:00:00'),
            $this->summary('3 days ago', '2026-12-15 12:00:00'),
            $this->summary('7 days ago', '2026-12-11 10:00:00'),
            $this->summary('8 days ago', '2026-12-10 10:00:00'),
            $this->summary('last year', '2025-11-02 10:00:00'),
        ]);

        self::assertSame(
            [
                ['today', 'Aujourd’hui', [['today', '00:10']]],
                ['yesterday', 'Hier', [['yesterday late', '17/12'], ['yesterday', '17/12']]],
                ['week', '7 derniers jours', [['3 days ago', '15/12'], ['7 days ago', '11/12']]],
                ['older', 'Plus anciennes', [['8 days ago', '10/12'], ['last year', '02/11/2025']]],
            ],
            array_map(static fn (array $g): array => [
                $g['key'],
                $g['label'],
                array_map(static fn (array $e): array => [$e['summary']->title, $e['when']], $g['entries']),
            ], $result),
        );
    }

    public function testNoConversationNoGroup(): void
    {
        self::assertSame([], new ConversationGroups(new MockClock())->group([]));
    }

    private function summary(string $title, string $utc): ConversationSummary
    {
        return new ConversationSummary(
            ConversationId::create(),
            $title,
            'question',
            new \DateTimeImmutable($utc, new \DateTimeZone('UTC')),
        );
    }
}
