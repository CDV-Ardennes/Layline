<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Rag;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool(
    'rechercher',
    'Recherche dans le Livre des cas World Sailing et dans les annexes des RCV (windsurf, kiteboard, match racing, courses par équipes, voile radiocommandée, classement, jurys, identification…). Renvoie les cas ou les règles d’annexe les plus pertinents, avec leur référence, pour les lire ensuite avec lire_cas ou lire_annexe.',
)]
final class RechercherTool
{
    private const int EXTRACT = 600;

    public function __construct(private readonly RcvSearch $search)
    {
    }

    /**
     * @param string      $requete situation ou question décrite avec les termes des règles (bords, engagement, zone, marque…), éventuellement des numéros de règle
     * @param string|null $type    "cas" pour ne chercher que dans le Livre des cas, "annexe" pour ne chercher que dans les annexes, vide pour les deux
     */
    public function __invoke(string $requete, ?string $type = null): string
    {
        $type = \in_array($type, RcvSearch::TYPES, true) ? $type : null;
        $results = $this->search->search($requete, $type);
        if ([] === $results) {
            return 'Aucun résultat.';
        }

        $lines = [];
        foreach ($results as $i => $metadata) {
            if ('cas' === $metadata['type']) {
                $lines[] = \sprintf("%d. %s (règles : %s)\n   %s\n   → lire_cas(%d)",
                    $i + 1, $metadata['reference'], implode(', ', $metadata['regles'] ?? []), $metadata['resume'] ?? '', $metadata['numero']);
            } else {
                $extract = mb_substr(trim((string) preg_replace('/\s+/', ' ', (string) $metadata->getText())), 0, self::EXTRACT);
                $lines[] = \sprintf("%d. %s\n   %s…\n   → lire_annexe(\"%s\")",
                    $i + 1, $metadata['reference'], $extract, preg_replace('/^Annexe [A-Z] – /', '', $metadata['reference']));
            }
        }

        return implode("\n", $lines);
    }
}
