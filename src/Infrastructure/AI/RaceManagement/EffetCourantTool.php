<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\RaceManagement;

use App\Domain\Exception\RaceManagementException;
use App\Domain\RaceManagement\WindOverWater;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool(
    'effet_courant',
    'Calcule l’effet du courant sur le vent ressenti par les bateaux (vent sur l’eau) : direction et force du vent sur l’eau, rotation par rapport au vent mesuré au mouillage, orientation de la ligne de départ, relèvement de la marque au vent, courant favorable ou contraire au près. À utiliser pour tout calcul d’angle lié au courant : ne calcule jamais toi-même.',
)]
final class EffetCourantTool
{
    /**
     * @param float $vent_noeuds         force du vent mesuré depuis un bateau au mouillage, en nœuds
     * @param float $vent_direction      direction d’où vient le vent, en degrés (0 = nord)
     * @param float $courant_noeuds      force du courant, en nœuds
     * @param float $courant_direction   direction vers laquelle porte le courant, en degrés (270 = courant qui porte à l’ouest)
     */
    public function __invoke(float $vent_noeuds, float $vent_direction, float $courant_noeuds, float $courant_direction): string
    {
        try {
            $wind = WindOverWater::of($vent_noeuds, $vent_direction, $courant_noeuds, $courant_direction);
        } catch (RaceManagementException) {
            return 'Calcul impossible : le vent doit être positif, et le courant ne peut pas annuler le vent.';
        }

        [$port, $starboard] = $wind->lineBearings();
        $shift = round($wind->shift);

        return implode("\n", [
            \sprintf('Vent mesuré au mouillage : %s° / %s nœuds. Courant : %s nœuds portant au %s°.',
                self::degrees($vent_direction), self::number($vent_noeuds), self::number($courant_noeuds), self::degrees($courant_direction)),
            \sprintf('Vent sur l’eau (ressenti par les bateaux) : %s° / %s nœuds, soit %s.',
                self::degrees($wind->direction), self::number($wind->speed),
                0.0 === $shift ? 'pas de rotation' : \sprintf('une rotation de %d° %s', abs($shift), $shift > 0 ? 'vers la droite' : 'vers la gauche')),
            \sprintf('Ligne de départ perpendiculaire au vent sur l’eau : depuis le milieu de la ligne, extrémité tribord (à droite face au vent) dans le %s°, extrémité bâbord dans le %s°. Marque au vent dans le %s° du milieu de la ligne.',
                self::degrees($starboard), self::degrees($port), self::degrees($wind->direction)),
            \sprintf('Dans l’axe du parcours : %s. En travers : %s.',
                abs($wind->alongAxis) < 0.05 ? 'pas de courant' : \sprintf('courant de %s nœuds %s', self::number(abs($wind->alongAxis)), $wind->alongAxis > 0 ? 'favorable au près (contraire au portant)' : 'contraire au près (favorable au portant)'),
                abs($wind->acrossAxis) < 0.05 ? 'pas de courant' : \sprintf('courant de %s nœuds vers la %s (face au vent)', self::number(abs($wind->acrossAxis)), $wind->acrossAxis > 0 ? 'droite' : 'gauche')),
            'Le parcours se règle sur le vent sur l’eau, pas sur le vent mesuré au mouillage.',
        ]);
    }

    private static function degrees(float $degrees): string
    {
        return str_pad((string) ((int) round($degrees) % 360), 3, '0', \STR_PAD_LEFT);
    }

    private static function number(float $value): string
    {
        $text = number_format($value, 1, ',', ' ');

        return str_ends_with($text, ',0') ? substr($text, 0, -2) : $text;
    }
}
