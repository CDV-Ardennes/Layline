<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Domain\Model\ConversationSummary;
use Symfony\Component\Clock\ClockInterface;

/**
 * Groups « Mes feuilles » by the day of their last message, in the time of the Ardennes: « Aujourd'hui », « Hier »,
 * « 7 derniers jours », « Plus anciennes ».
 *
 * @phpstan-type Entry array{summary: ConversationSummary, when: string}
 * @phpstan-type Group array{key: string, label: string, entries: list<Entry>}
 */
final class ConversationGroups
{
    private const array LABELS = [
        'today' => 'Aujourd’hui',
        'yesterday' => 'Hier',
        'week' => '7 derniers jours',
        'older' => 'Plus anciennes',
    ];

    private readonly \DateTimeZone $timezone;

    public function __construct(private readonly ClockInterface $clock)
    {
        $this->timezone = new \DateTimeZone('Europe/Paris');
    }

    /**
     * @param list<ConversationSummary> $summaries sorted by last activity, the most recent first
     *
     * @return list<Group> in the order of the summaries
     */
    public function group(array $summaries): array
    {
        $today = $this->clock->now()->setTimezone($this->timezone)->setTime(0, 0);

        $groups = [];
        foreach ($summaries as $summary) {
            $at = $summary->lastMessageAt->setTimezone($this->timezone);
            $days = (int) $today->diff($at->setTime(0, 0))->format('%r%a');
            $key = match (true) {
                $days >= 0 => 'today', // a clock a little behind the database's is still today
                -1 === $days => 'yesterday',
                $days >= -7 => 'week',
                default => 'older',
            };
            $when = match (true) {
                'today' === $key => $at->format('H:i'),
                $at->format('Y') === $today->format('Y') => $at->format('d/m'),
                default => $at->format('d/m/Y'),
            };

            $last = array_key_last($groups);
            if (null === $last || $groups[$last]['key'] !== $key) {
                $groups[] = ['key' => $key, 'label' => self::LABELS[$key], 'entries' => []];
                $last = array_key_last($groups);
            }
            $groups[$last]['entries'][] = ['summary' => $summary, 'when' => $when];
        }

        return $groups;
    }
}
