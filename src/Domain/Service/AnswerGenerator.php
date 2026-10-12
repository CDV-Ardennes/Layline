<?php
declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\Model\Conversation;

interface AnswerGenerator
{
    /**
     * Streams the answer to the conversation's pending question.
     *
     * @return iterable<AnswerEvent> text chunks and lookups, in order
     */
    public function generate(Conversation $conversation): iterable;
}
