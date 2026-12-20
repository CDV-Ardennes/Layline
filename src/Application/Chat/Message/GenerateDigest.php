<?php
declare(strict_types=1);

namespace App\Application\Chat\Message;

final readonly class GenerateDigest
{
    public function __construct(public string $conversationId)
    {
    }
}
