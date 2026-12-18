<?php
declare(strict_types=1);

namespace App\Domain\Service;

interface TitleWriter
{
    /**
     * Writes a short French title for a conversation, from its first question and its answer.
     */
    public function write(string $question, string $answer): string;
}
