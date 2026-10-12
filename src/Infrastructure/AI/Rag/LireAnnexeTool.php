<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Rag;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('lire_annexe', 'Lit une règle d’une annexe des RCV à partir de sa référence : une règle propre à l’annexe (« C2.3 », « B4 », « E6.1 ») ou une règle des RCV telle que modifiée par l’annexe (« B 44.2 » pour la règle 44.2 en windsurf, « F 18.2 » en kiteboard). Avec une seule lettre (« C »), donne la liste des règles de l’annexe.')]
final class LireAnnexeTool
{
    public function __construct(private readonly RcvCorpus $corpus)
    {
    }

    /**
     * @param string $reference référence de la règle d’annexe (« C2.3 », « B4 », « B 44.2 ») ou lettre de l’annexe (« C »)
     */
    public function __invoke(string $reference): string
    {
        $rule = $this->corpus->annexRule($reference);
        if (null !== $rule) {
            // an RCV rule modified by the appendix is always given whole (44 with 44.1 and 44.2)
            return $rule->annexTitle."\n\n".($this->corpus->restatedRule($rule) ?? $rule->markdown);
        }

        $letter = strtoupper((string) preg_replace('/^annexe\s*/i', '', trim($reference)))[0] ?? '';
        $references = '' === $letter ? [] : $this->corpus->annexReferences($letter);

        return [] === $references
            ? \sprintf('Aucune règle d’annexe ne correspond à « %s ». Utilise rechercher pour trouver la bonne référence.', $reference)
            : \sprintf("Règles de l’annexe %s : %s.\nLis une règle avec lire_annexe(\"%s…\").", $letter, implode(' ; ', $references), $references[0]);
    }
}
