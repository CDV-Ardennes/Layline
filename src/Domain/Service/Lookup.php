<?php
declare(strict_types=1);

namespace App\Domain\Service;

/**
 * The assistant is consulting a reference (case book, appendix) before answering.
 */
final readonly class Lookup implements AnswerEvent
{
    /**
     * @param string $label what is being looked up, shown to the user ("Lecture du cas 81…")
     */
    public function __construct(public string $label)
    {
    }
}
