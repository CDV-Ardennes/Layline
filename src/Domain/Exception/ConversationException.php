<?php
declare(strict_types=1);

namespace App\Domain\Exception;

use App\Domain\ValueObject\Id\ConversationId;

final class ConversationException extends \DomainException implements Exception
{
    public static function notFound(ConversationId $id): self
    {
        return new self(\sprintf('Conversation "%s" not found.', $id));
    }

    public static function emptyQuestion(): self
    {
        return new self('A question cannot be empty.');
    }

    public static function nothingToAnswer(): self
    {
        return new self('There is no pending question to answer.');
    }
}
