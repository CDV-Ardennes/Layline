<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Rag;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('lire_cas', 'Lit le texte complet d’un cas du Livre des cas World Sailing (faits, questions, décision) à partir de son numéro.')]
final class LireCasTool
{
    public function __construct(private readonly RcvCorpus $corpus)
    {
    }

    /**
     * @param int $numero numéro du cas, par exemple 81 pour le « Cas 81 »
     */
    public function __invoke(int $numero): string
    {
        $case = $this->corpus->case($numero);

        return null === $case
            ? \sprintf('Le cas %d n’existe pas dans le Livre des cas 2025-2028 (numéro supprimé, retiré pour révision ou inexistant).', $numero)
            : $case->markdown;
    }
}
