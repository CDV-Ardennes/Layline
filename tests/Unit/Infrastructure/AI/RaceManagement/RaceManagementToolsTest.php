<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI\RaceManagement;

use App\Infrastructure\AI\RaceManagement\EffetCourantTool;
use App\Infrastructure\AI\RaceManagement\SpeedChart;
use App\Infrastructure\AI\RaceManagement\TempsCibleTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpeedChart::class)]
#[CoversClass(TempsCibleTool::class)]
#[CoversClass(EffetCourantTool::class)]
final class RaceManagementToolsTest extends TestCase
{
    private const string CHART = __DIR__.'/../../../../../data/divers/temps-cible.csv';

    private TempsCibleTool $tempsCible;

    protected function setUp(): void
    {
        $this->tempsCible = new TempsCibleTool(new SpeedChart(self::CHART));
    }

    public function testTheChartKnowsClassesUnderTheirUsualNames(): void
    {
        $chart = new SpeedChart(self::CHART);

        self::assertSame('ILCA 7', $chart->boatClass('ilca7'));
        self::assertSame('ILCA 6', $chart->boatClass('Laser Radial'));
        self::assertSame('470 Mixte', $chart->boatClass('470'));
        self::assertSame('ILCA 6 jeunes', $chart->boatClass('ILCA 6 Jeunes'));
        self::assertNull($chart->boatClass('Optimist'));
        self::assertSame('8-12', SpeedChart::windRange(8));
        self::assertSame('15+', SpeedChart::windRange(25));
        self::assertNull(SpeedChart::windRange(4.9));
    }

    public function testDurationOfACourse(): void
    {
        $text = ($this->tempsCible)('ILCA 7', 6, 'banane', 3, longueur_bord_milles: 0.5);

        self::assertStringContainsString('ILCA 7, vent 6 nœuds : vitesses de la plage 5-8 nœuds : près 19 min/mille, portant 16 min/mille, largue 14,5 min/mille.', $text);
        self::assertStringContainsString('Parcours banane, 3 tours, bord de près de 0,5 mille : environ 53 min (près 29 min, portant 24 min).', $text);
        self::assertStringContainsString('ne tient compte ni du courant', $text);
    }

    public function testLegLengthForATargetTime(): void
    {
        // 12-15 knots, trapezoid O2: 1 nm takes 54.86 min
        $text = ($this->tempsCible)('ILCA 7', 13, 'trapèze', 2, duree_minutes: 54.86);

        self::assertStringContainsString('Parcours trapèze, 2 tours, bord de près de 1 mille', $text);
        self::assertStringContainsString('Pour 55 min ± 5 % : bord de près entre 0,95 et 1,05 mille.', $text);
    }

    public function testWhatTheToolCannotCompute(): void
    {
        self::assertStringContainsString('Séries disponibles : ILCA 7, ILCA 6', ($this->tempsCible)('Optimist', 10, 'banane', 2, 1.0));
        self::assertStringContainsString('commencent à 5 nœuds', ($this->tempsCible)('ILCA 7', 3, 'banane', 2, 1.0));
        self::assertStringContainsString('« banane » ou « trapeze »', ($this->tempsCible)('ILCA 7', 10, 'triangle', 2, 1.0));
        self::assertStringContainsString('soit la longueur', ($this->tempsCible)('ILCA 7', 10, 'banane', 2));
        self::assertStringContainsString('seul le parcours banane', ($this->tempsCible)('Nacra 17', 10, 'trapeze', 2, 1.0));
    }

    public function testEffectOfTheCurrent(): void
    {
        $text = new EffetCourantTool()(12, 0, 2, 270);

        self::assertStringContainsString('Vent sur l’eau (ressenti par les bateaux) : 351° / 12,2 nœuds, soit une rotation de 9° vers la gauche.', $text);
        self::assertStringContainsString('extrémité tribord (à droite face au vent) dans le 081°, extrémité bâbord dans le 261°. Marque au vent dans le 351°', $text);
        self::assertStringContainsString('courant de 2 nœuds vers la gauche (face au vent)', $text);
    }

    public function testACurrentAgainstTheWindIsFavourableUpwind(): void
    {
        // wind from 000°, current setting 000° (towards the wind)
        self::assertStringContainsString('favorable au près', new EffetCourantTool()(10, 0, 1.5, 0));
        self::assertStringContainsString('pas de rotation', new EffetCourantTool()(10, 0, 1.5, 0));
    }
}
