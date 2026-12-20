<?php
declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\Model\Conversation;

interface DigestWriter
{
    /**
     * Writes a French summary of a conversation, in Markdown: the situation, the conclusions, the rules and cases cited.
     */
    public function write(Conversation $conversation): string;
}
