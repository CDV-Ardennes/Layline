<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Rag;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;
use Symfony\AI\Store\Document\Metadata;

#[AsTool(
    'rechercher',
    'Recherche dans le Livre des cas World Sailing, dans les annexes des RCV (windsurf, kiteboard, match racing, courses par équipes, voile radiocommandée, classement, jurys, identification…) et dans les documents de l’arbitrage (Manuel du juge : instruction, témoins, vidéo, réparation, règle 69, conciliation, jugement sur l’eau ; Guide mauvaise conduite ; Directives CCA ; Recommandations course en flotte : ligne, vent, parcours ; Guide du commissaire de régate ; IC type et AC type ; Code de l’arbitre…). Renvoie les références les plus pertinentes, à lire ensuite avec lire_cas, lire_annexe ou lire_document.',
)]
final class RechercherTool
{
    private const int EXTRACT = 600;

    public function __construct(private readonly RcvSearch $search)
    {
    }

    /**
     * @param string      $requete situation ou question décrite avec les termes des règles (bords, engagement, zone, marque…), éventuellement des numéros de règle
     * @param string|null $type    "cas" pour le Livre des cas, "annexe" pour les annexes des RCV, "document" pour les documents de l’arbitrage, vide pour tout
     * @param string|null $role    "jury", "comite-course" ou "comite-technique" pour privilégier les documents écrits pour ce rôle, vide sinon
     */
    public function __invoke(string $requete, ?string $type = null, ?string $role = null): string
    {
        $type = \in_array($type, RcvSearch::TYPES, true) ? $type : null;
        $role = \in_array($role, RcvSearch::ROLES, true) ? $role : null;
        $results = $this->search->search($requete, $type, role: $role);
        if ([] === $results) {
            return 'Aucun résultat.';
        }

        $lines = [];
        foreach ($results as $i => $metadata) {
            if ('cas' === $metadata['type']) {
                $lines[] = \sprintf("%d. %s (règles : %s)\n   %s\n   → lire_cas(%d)",
                    $i + 1, $metadata['reference'], implode(', ', $metadata['regles'] ?? []), $metadata['resume'] ?? '', $metadata['numero']);
            } elseif ('document' === $metadata['type']) {
                $lines[] = \sprintf("%d. %s%s (%s)%s\n   %s…\n   → lire_document(\"%s\")",
                    $i + 1, $metadata['reference'], str_ends_with($metadata['reference'], $metadata['titre']) ? '' : ' – '.$metadata['titre'], $metadata['statut'],
                    null === ($metadata['avertissement'] ?? null) ? '' : "\n   Avertissement : ".$metadata['avertissement'],
                    self::extract($metadata), $metadata['reference']);
            } else {
                $extract = self::extract($metadata);
                $lines[] = \sprintf("%d. %s\n   %s…\n   → lire_annexe(\"%s\")",
                    $i + 1, $metadata['reference'], $extract, preg_replace('/^Annexe [A-Z] – /', '', $metadata['reference']));
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Start of the indexed text, on one line, without the context lines (titles) put before it.
     */
    private static function extract(Metadata $metadata): string
    {
        $text = (string) $metadata->getText();
        if ('document' === $metadata['type']) {
            $text = (string) preg_replace('/\A.*?\n\n(?:#{2,4} [^\n]*\n+)?/s', '', $text);
        }

        return mb_substr(trim((string) preg_replace('/\s+/', ' ', $text)), 0, self::EXTRACT);
    }
}
