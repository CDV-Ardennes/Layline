<?php
declare(strict_types=1);

namespace App\Domain\Service;

/**
 * Something happening while an answer is generated: a piece of text, a reasoning step, a lookup in the references, or
 * the question card that ends the turn.
 */
interface AnswerEvent
{
}
