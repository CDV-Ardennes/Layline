<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\RaceDocument;

use App\Domain\RaceDocument\Template;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool(
    'champs_modele',
    'Liste ce qu’il faut décider pour rédiger un avis de course (AC) ou des instructions de course (IC) à partir d’un modèle FFVoile : les champs à remplir (identifiant, libellé, phrase où il apparaît), les options à choisir et les indications à l’organisateur, clause par clause. Modèles : « IC type VL », « IC type habitable », « AC type VL », « AC type habitable », « AC type VL simplifié » (5C-5B), « AC type habitable simplifié » (5C-5B). Toujours l’appeler avant generer_modele.',
)]
final class ChampsModeleTool
{
    public function __construct(private readonly RaceDocumentTemplates $templates)
    {
    }

    /**
     * @param string $modele nom du modèle, par exemple « IC type VL » ou « AC type habitable simplifié »
     */
    public function __invoke(string $modele): string
    {
        $template = $this->templates->get($modele);
        if (null === $template) {
            return \sprintf('Modèle inconnu : « %s ». Modèles disponibles : %s.', $modele, implode(' ; ', $this->templates->names()));
        }

        $lines = [\sprintf('%s – %s', $template->reference, $template->title), ''];
        $fixed = [];
        foreach ($template->clauses as $clause) {
            $fields = $template->fields($clause);
            $options = $template->options($clause);
            $notes = $template->notes($clause);
            if ([] === $fields && [] === $options && [] === $notes) {
                $fixed[] = $clause->key;
                continue;
            }
            $lines[] = \sprintf('[%s] %s', $clause->key, self::heading($clause->number, $clause->title));
            foreach ($fields as $field) {
                $lines[] = \sprintf('- champ %s : %s%s — « %s »', $field->id, $field->label,
                    [] === $field->choices ? '' : ' (choix : '.implode(' / ', $field->choices).')', $field->context);
            }
            foreach ($options as $option) {
                $lines[] = \sprintf('- option %s : « %s »', $option->id, $option->excerpt);
            }
            foreach ($notes as $note) {
                $lines[] = '- indication : '.$note;
            }
        }

        $lines[] = '';
        $lines[] = \sprintf('Clauses sans rien à décider (texte fixe, gardées telles quelles sauf omission) : %s.', implode(', ', $fixed));
        $lines[] = \sprintf('Une clause omise (« omettre ») est retirée avec ses sous-clauses ; « %s » est l’en-tête du document. Une option choisie exclut les autres options de la même clause.', Template::HEADER);

        return implode("\n", $lines);
    }

    private static function heading(string $number, string $title): string
    {
        return '' === $number ? $title : $number.' '.$title;
    }
}
