<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\ValueObject\Id\ConversationId;

/**
 * A conversation as « Mes feuilles » lists it: its title, else its first question, and its last activity.
 */
final readonly class ConversationSummary
{
    public function __construct(
        public ConversationId $id,
        public ?string $title,
        public ?string $firstQuestion,
        public \DateTimeImmutable $lastMessageAt,
    ) {
    }

    public function label(): string
    {
        return $this->title ?? $this->firstQuestion ?? '';
    }
}
