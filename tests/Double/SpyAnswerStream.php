<?php
declare(strict_types=1);

namespace App\Tests\Double;

use App\Application\Chat\AnswerStream;
use App\Domain\Model\ChatMessage;
use App\Domain\Model\QuestionSet;
use App\Domain\ValueObject\Id\ConversationId;

final class SpyAnswerStream implements AnswerStream
{
    /** @var list<array{string, string}> event type and payload, in publish order */
    public array $events = [];

    /** the question card of the last answer done */
    public ?QuestionSet $questions = null;

    public function delta(ConversationId $conversationId, string $text): void
    {
        $this->events[] = ['delta', $text];
    }

    public function progress(ConversationId $conversationId, string $label): void
    {
        $this->events[] = ['progress', $label];
    }

    public function done(ConversationId $conversationId, ChatMessage $answer): void
    {
        $this->events[] = ['done', $answer->content];
        $this->questions = $answer->questions();
    }

    public function error(ConversationId $conversationId): void
    {
        $this->events[] = ['error', ''];
    }

    public function title(ConversationId $conversationId, string $title): void
    {
        $this->events[] = ['title', $title];
    }

    public function digest(ConversationId $conversationId): void
    {
        $this->events[] = ['digest', (string) $conversationId];
    }

    public function digestFailed(ConversationId $conversationId): void
    {
        $this->events[] = ['digest-failed', (string) $conversationId];
    }

    /**
     * @return list<string>
     */
    public function deltas(): array
    {
        return array_values(array_map(static fn (array $e): string => $e[1], array_filter($this->events, static fn (array $e): bool => 'delta' === $e[0])));
    }
}
