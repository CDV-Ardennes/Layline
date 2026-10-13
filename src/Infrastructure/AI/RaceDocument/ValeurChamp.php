<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\RaceDocument;

/**
 * Value of a template field, as the model sends it to generer_modele.
 */
final readonly class ValeurChamp
{
    /**
     * @param string $champ  identifiant du champ donné par champs_modele, par exemple « 12.3#1 »
     * @param string $valeur texte à publier à la place du champ
     */
    public function __construct(
        public string $champ,
        public string $valeur,
    ) {
    }
}
