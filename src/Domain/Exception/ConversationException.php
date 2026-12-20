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

    public static function noPendingQuestions(): self
    {
        return new self('There is no question card to answer.');
    }

    public static function answersMismatch(int $questions, int $answers): self
    {
        return new self(\sprintf('The question card has %d questions, %d answers were given.', $questions, $answers));
    }

    public static function unanswered(): self
    {
        return new self('Every question needs an answer, unless the document is generated now.');
    }

    public static function nothingToDigest(): self
    {
        return new self('A conversation can only be summarised once it has an answer, and while no answer is pending.');
    }

    public static function nothingToShare(): self
    {
        return new self('A conversation can only be shared once it has an answer.');
    }
}
