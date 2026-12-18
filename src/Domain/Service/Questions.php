<?php
declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\Model\QuestionSet;

/**
 * The assistant needs information: its answer is a question card, and its turn ends there.
 */
final readonly class Questions implements AnswerEvent
{
    public function __construct(public QuestionSet $set)
    {
    }
}
