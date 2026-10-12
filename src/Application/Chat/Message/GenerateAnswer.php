<?php
declare(strict_types=1);

namespace App\Application\Chat\Message;

final readonly class GenerateAnswer
{
    public function __construct(public string $conversationId)
    {
    }
}
