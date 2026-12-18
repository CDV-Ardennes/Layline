<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\RaceDocument;

use App\Domain\Model\Conversation;
use App\Domain\RaceCourse\Course;
use App\Domain\RaceDocument\TemplateField;
use App\Infrastructure\AI\ConversationContext;
use App\Infrastructure\RaceCourse\CourseDiagramUrls;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool(
    'generer_modele',
    'Rédige l’avis de course (AC) ou les instructions de course (IC) d’une épreuve à partir d’un modèle FFVoile, en Markdown prêt à publier : remplace les champs par les valeurs données, garde les options choisies, retire les clauses omises et les indications à l’organisateur. Les identifiants (champs, options, clauses) sont ceux donnés par champs_modele. Un champ sans valeur devient « [À COMPLÉTER : …] ». Les parcours tracés avec tracer_parcours remplissent l’annexe PARCOURS des IC (schéma et ordre de passage). Le document est gardé dans la conversation : l’utilisateur le télécharge en PDF.',
)]
final class GenererModeleTool
{
    /** the field of the IC that describes the courses: {{description des parcours}} in Annexe PARCOURS */
    private const string COURSES = 'description des parcours';

    public function __construct(
        private readonly RaceDocumentTemplates $templates,
        private readonly ConversationContext $context,
        private readonly CourseDiagramUrls $urls,
    ) {
    }

    /**
     * @param string            $modele   nom du modèle, par exemple « IC type VL »
     * @param list<ValeurChamp> $valeurs  valeur de chaque champ connu, par identifiant de champ (« 12.3#1 »)
     * @param list<string>      $options  identifiants des options retenues, une par clause à options (« 14.3/2 »)
     * @param list<string>      $omettre  clauses à retirer, par numéro ou identifiant (« 9.3 », « plantes »)
     * @param list<string>      $parcours noms des parcours tracés avec tracer_parcours, dans l’ordre de l’annexe PARCOURS des IC (« L2 », « L3 », « Trapèze intérieur »)
     */
    public function __invoke(string $modele, array $valeurs = [], array $options = [], array $omettre = [], array $parcours = []): string
    {
        $template = $this->templates->get($modele);
        if (null === $template) {
            return \sprintf('Modèle inconnu : « %s ». Modèles disponibles : %s.', $modele, implode(' ; ', $this->templates->names()));
        }

        $values = [];
        foreach ($valeurs as $valeur) {
            $values[$valeur->champ] = $valeur->valeur;
        }
        $conversation = $this->context->conversation();
        $courses = $unknownCourses = [];
        foreach ($parcours as $name) {
            $course = $conversation?->course($name);
            if (null === $course) {
                $unknownCourses[] = $name;
            } else {
                $courses[$course->slug()] = $course;
            }
        }
        $annex = $template->field(self::COURSES);
        if (null !== $conversation && null !== $annex && [] !== $courses) {
            $values[$annex->id] = $this->annex($conversation, $courses);
        }
        $document = $template->fill($values, $options, $omettre);
        if (null !== $conversation) {
            $conversation->draftDocument($template->document, $template->type(), $document->event, $document->markdown, null === $annex ? [] : array_values($courses));
            $this->context->save();
        }

        $lines = [\sprintf('Document rédigé à partir du modèle %s (%s).', $template->reference, $template->title)];
        if ([] !== $document->unknown) {
            $lines[] = 'Identifiants inconnus, ignorés : '.implode(', ', $document->unknown).'. Vérifie-les avec champs_modele.';
        }
        if ([] !== $unknownCourses) {
            $lines[] = 'Parcours inconnus, ignorés : '.implode(', ', $unknownCourses).'. Trace-les d’abord avec tracer_parcours.';
        }
        if ([] !== $courses && null === $annex) {
            $lines[] = 'Ce modèle n’a pas d’annexe PARCOURS : parcours ignorés.';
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
        $lines[] = 'Recopie le bloc ci-dessous en entier et sans rien changer dans ta réponse : l’utilisateur le copie ou le télécharge (en .md ou en PDF).';
        $lines[] = '';
        $lines[] = "````markdown\n".$document->markdown.'````';

        return implode("\n", $lines);
    }

    /**
     * The Annexe PARCOURS: for each course, its diagram, its rounding order, the sides of its marks and its angles.
     *
     * @param array<string, Course> $courses
     */
    private function annex(Conversation $conversation, array $courses): string
    {
        $parts = [];
        foreach ($courses as $slug => $course) {
            $parts[] = \sprintf('### Parcours %s', $course->name);
            $parts[] = ucfirst($course->shape->label()).'.';
            $parts[] = \sprintf('![Parcours %s](%s)', $course->name, $this->urls->url($conversation->id, $slug));
            $parts[] = 'Ordre de passage : '.$course->roundingOrder().'.';
            $parts[] = $course->sides();
            if ('' !== $course->angles()) {
                $parts[] = $course->angles();
            }
        }

        return implode("\n\n", $parts);
    }
}
