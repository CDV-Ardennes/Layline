<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\RaceCourse;

use App\Domain\Exception\CourseException;
use App\Domain\RaceCourse\CoursePresets;
use App\Domain\RaceCourse\LinePosition;
use App\Domain\RaceCourse\Shape;
use App\Domain\RaceCourse\Side;
use App\Infrastructure\AI\ConversationContext;
use App\Infrastructure\RaceCourse\CourseDiagramUrls;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool(
    'tracer_parcours',
    'Trace le schéma d’un parcours des instructions de course (IC) et donne son ordre de passage des marques : parcours de l’Annexe S des RCV (L, LA, W, WA, TL, TW, de 2 à 4 tours), parcours banane, triangle (45-90-45 ou 60-60-60) ou trapèze. Le parcours est gardé dans la conversation sous son nom : à donner ensuite dans « parcours » de generer_modele pour l’annexe PARCOURS des IC. Un parcours de même nom est remplacé.',
)]
final class TracerParcoursTool
{
    public function __construct(
        private readonly ConversationContext $context,
        private readonly CourseDiagramUrls $urls,
    ) {
    }

    /**
     * @param string            $nom     nom du parcours, tel que le signal ou les IC l’annoncent : « L2 », « TW3 », « Trapèze intérieur »
     * @param Shape             $forme   forme du parcours : L, LA, W, WA, TL, TW (Annexe S), banane (au vent / sous le vent), triangle-45-90-45, triangle-60-60-60, trapeze
     * @param int               $tours   pour l’Annexe S, le chiffre du signal (L3 : 3) ; sinon le nombre de tours
     * @param list<string>|null $ordre   ordre de passage des marques, seulement s’il diffère de celui de la forme : par exemple ["1", "4", "1", "2", "3"] pour un trapèze intérieur. Marques numérotées de la forme, « 1a » pour une marque de dégagement, « 2t/2b » pour une porte
     * @param Side              $cote    côté duquel laisser les marques (portes exceptées)
     * @param LinePosition      $depart  position de la ligne de départ
     * @param LinePosition|null $arrivee position de la ligne d’arrivée, seulement si elle diffère de celle de la forme (sous le vent pour L, LA, TL ; sur un largue pour le trapèze ; au vent sinon)
     */
    public function __invoke(
        string $nom,
        Shape $forme,
        int $tours,
        ?array $ordre = null,
        Side $cote = Side::Port,
        LinePosition $depart = LinePosition::Leeward,
        ?LinePosition $arrivee = null,
    ): string {
        $conversation = $this->context->conversation();
        if (null === $conversation) {
            return 'Le tracé d’un parcours n’est possible que dans une conversation.';
        }
        try {
            $course = CoursePresets::build($forme, $tours, $nom, $ordre, $cote, $depart, $arrivee);
        } catch (CourseException $e) {
            return $e->getMessage();
        }
        $conversation->defineCourse($course);
        $this->context->save();

        $lines = [
            \sprintf('Parcours %s tracé (%s), gardé dans la conversation sous le nom « %s ».', $course->name, $course->shape->label(), $course->name),
            'Ordre de passage : '.$course->roundingOrder().'.',
            $course->sides(),
        ];
        if ('' !== $course->angles()) {
            $lines[] = $course->angles();
        }
        $lines[] = \sprintf('Départ %s, arrivée %s.', $course->start->position->label(), $course->finish->position->label());
        $lines[] = '';
        $lines[] = 'Montre le schéma dans ta réponse en recopiant telle quelle la ligne d’image suivante :';
        $lines[] = \sprintf('![Parcours %s](%s)', $course->name, $this->urls->url($conversation->id, $course->slug()));

        return implode("\n", $lines);
    }
}
