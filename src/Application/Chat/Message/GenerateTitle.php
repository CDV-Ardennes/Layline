<?php
declare(strict_types=1);

namespace App\Application\Chat\Message;

final readonly class GenerateTitle
{
    public function __construct(public string $conversationId)
    {
    }
}
