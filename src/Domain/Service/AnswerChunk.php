<?php
declare(strict_types=1);

namespace App\Domain\Service;

final readonly class AnswerChunk implements AnswerEvent
{
    public function __construct(public string $text)
    {
    }
}
