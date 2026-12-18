<?php
declare(strict_types=1);

namespace App\Domain\Model;

/**
 * How a question of a question card is answered.
 */
enum QuestionKind: string
{
    /** one large button per answer */
    case Single = 'choix';
    /** checkboxes: the classes of an event, the optional clauses to keep */
    case Multiple = 'choix-multiples';
    /** free text: names, dates, places, amounts */
    case Text = 'texte';

    public function hasChoices(): bool
    {
        return self::Text !== $this;
    }
}
