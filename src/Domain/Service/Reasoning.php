<?php
declare(strict_types=1);

namespace App\Domain\Service;

/**
 * The assistant is thinking before writing (or after reading references).
 */
final readonly class Reasoning implements AnswerEvent
{
    /**
     * @param string $label what is happening, shown to the user ("Analyse de la situation…")
     */
    public function __construct(public string $label)
    {
    }
}
