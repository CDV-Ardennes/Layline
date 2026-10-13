<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\RaceDocument;

use App\Domain\RaceDocument\TemplateField;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool(
    'generer_modele',
    'Rédige l’avis de course (AC) ou les instructions de course (IC) d’une épreuve à partir d’un modèle FFVoile, en Markdown prêt à publier : remplace les champs par les valeurs données, garde les options choisies, retire les clauses omises et les indications à l’organisateur. Les identifiants (champs, options, clauses) sont ceux donnés par champs_modele. Un champ sans valeur devient « [À COMPLÉTER : …] ».',
)]
final class GenererModeleTool
{
    public function __construct(private readonly RaceDocumentTemplates $templates)
    {
    }

    /**
     * @param string            $modele  nom du modèle, par exemple « IC type VL »
     * @param list<ValeurChamp> $valeurs valeur de chaque champ connu, par identifiant de champ (« 12.3#1 »)
     * @param list<string>      $options identifiants des options retenues, une par clause à options (« 14.3/2 »)
     * @param list<string>      $omettre clauses à retirer, par numéro ou identifiant (« 9.3 », « plantes »)
     */
    public function __invoke(string $modele, array $valeurs = [], array $options = [], array $omettre = []): string
    {
        $template = $this->templates->get($modele);
        if (null === $template) {
            return \sprintf('Modèle inconnu : « %s ». Modèles disponibles : %s.', $modele, implode(' ; ', $this->templates->names()));
        }

        $values = [];
        foreach ($valeurs as $valeur) {
            $values[$valeur->champ] = $valeur->valeur;
        }
        $document = $template->fill($values, $options, $omettre);

        $lines = [\sprintf('Document rédigé à partir du modèle %s (%s).', $template->reference, $template->title)];
        if ([] !== $document->unknown) {
            $lines[] = 'Identifiants inconnus, ignorés : '.implode(', ', $document->unknown).'. Vérifie-les avec champs_modele.';
        }
        $lines[] = [] === $document->missing
            ? 'Tous les champs sont remplis.'
            : \sprintf('À compléter (%d) : %s.', \count($document->missing), implode(' ; ', array_map(
                static fn (TemplateField $f): string => $f->id.' '.$f->label,
                $document->missing,
            )));
        if ([] !== $document->undecided) {
            $lines[] = 'Options non choisies, toutes gardées sous « [À CHOISIR] » : clauses '.implode(', ', $document->undecided).'.';
        }
        $lines[] = 'Recopie le bloc ci-dessous en entier et sans rien changer dans ta réponse : l’utilisateur le copie ou le télécharge.';
        $lines[] = '';
        $lines[] = "````markdown\n".$document->markdown.'````';

        return implode("\n", $lines);
    }
}
