<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\RaceManagement;

use App\Domain\Exception\RaceManagementException;
use App\Domain\RaceManagement\Course;
use App\Domain\RaceManagement\CourseTime;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool(
    'temps_cible',
    'Calcule, d’après les tableaux de vitesses World Sailing, la durée d’une course pour une longueur de bord de près donnée, ou la longueur du bord de près pour obtenir une durée cible. Parcours banane (aller-retour) ou trapèze, séries olympiques et jeunes (ILCA 7, ILCA 6, 470, 49er, 49erFX, Nacra 17, 420, 29er…). À utiliser pour tout calcul de temps ou de longueur de parcours : ne calcule jamais toi-même.',
)]
final class TempsCibleTool
{
    public function __construct(private readonly SpeedChart $chart)
    {
    }

    /**
     * @param string     $classe               série, par exemple « ILCA 7 », « 420 », « 49er »
     * @param float      $vent_noeuds          force du vent en nœuds
     * @param string     $parcours             « banane » (aller-retour au vent / sous le vent) ou « trapeze »
     * @param int        $tours                nombre de tours (de bords de près)
     * @param float|null $longueur_bord_milles longueur du bord de près en milles, pour calculer la durée
     * @param float|null $duree_minutes        durée cible en minutes, pour calculer la longueur du bord de près
     */
    public function __invoke(string $classe, float $vent_noeuds, string $parcours, int $tours, ?float $longueur_bord_milles = null, ?float $duree_minutes = null): string
    {
        $class = $this->chart->boatClass($classe);
        if (null === $class) {
            return \sprintf('Pas de tableau de vitesses pour « %s ». Séries disponibles : %s.', $classe, implode(', ', $this->chart->classes()));
        }
        $range = SpeedChart::windRange($vent_noeuds);
        if (null === $range) {
            return 'Les tableaux de vitesses commencent à 5 nœuds : pas d’estimation en dessous.';
        }
        $course = Course::tryFrom(strtolower(str_replace('è', 'e', trim($parcours))));
        if (null === $course) {
            return 'Parcours inconnu : indique « banane » ou « trapeze ».';
        }
        if (null === $longueur_bord_milles && null === $duree_minutes) {
            return 'Indique soit la longueur du bord de près (longueur_bord_milles), soit la durée cible (duree_minutes).';
        }

        $speeds = $this->chart->speeds($class, $range);
        \assert(null !== $speeds);
        try {
            $time = null !== $duree_minutes
                ? CourseTime::forTarget($speeds, $course, $tours, $duree_minutes)
                : CourseTime::of($speeds, $course, $tours, (float) $longueur_bord_milles);
        } catch (RaceManagementException) {
            return Course::Trapezoid === $course && null === $speeds->reach
                ? \sprintf('Pas de vitesse au largue pour %s : seul le parcours banane peut être calculé.', $class)
                : 'Calcul impossible avec ces valeurs (nombre de tours ou durée trop faible).';
        }

        $lines = [\sprintf('%s, vent %s nœuds : vitesses de la plage %s nœuds : près %s min/mille, portant %s min/mille%s.',
            $class, self::number($vent_noeuds, 0), $range, self::number($speeds->upwind), self::number($speeds->downwind),
            null === $speeds->reach ? '' : ', largue '.self::number($speeds->reach).' min/mille')];

        $lines[] = \sprintf('Parcours %s, %d tour%s, bord de près de %s mille : environ %s min (près %s min, portant %s min%s).',
            Course::Trapezoid === $course ? 'trapèze' : 'banane', $tours, $tours > 1 ? 's' : '', self::number($time->legLength, 2),
            self::number($time->minutes(), 0), self::number($time->upwindMinutes, 0), self::number($time->downwindMinutes, 0),
            Course::Trapezoid === $course ? ', largues '.self::number($time->reachMinutes, 0).' min' : '');

        if (null !== $duree_minutes) {
            $short = CourseTime::forTarget($speeds, $course, $tours, $duree_minutes * (1 - CourseTime::TOLERANCE));
            $long = CourseTime::forTarget($speeds, $course, $tours, $duree_minutes * (1 + CourseTime::TOLERANCE));
            $lines[] = \sprintf('Pour %s min ± 5 %% : bord de près entre %s et %s mille.', self::number($duree_minutes, 0), self::number($short->legLength, 2), self::number($long->legLength, 2));
        }

        $lines[] = 'Source : tableaux de vitesses des séries (World Sailing, D. Campbell James). Estimation indicative : ne tient compte ni du courant ni de l’état de la mer. Trapèze : largue aux deux tiers du bord de près, dernier largue de 0,15 mille.';

        return implode("\n", $lines);
    }

    private static function number(float $value, int $decimals = 1): string
    {
        $text = number_format($value, $decimals, ',', ' ');

        return str_contains($text, ',') ? rtrim(rtrim($text, '0'), ',') : $text;
    }
}
