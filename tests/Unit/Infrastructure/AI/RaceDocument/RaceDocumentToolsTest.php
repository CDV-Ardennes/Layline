<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI\RaceDocument;

use App\Domain\RaceDocument\Template;
use App\Infrastructure\AI\RaceDocument\ChampsModeleTool;
use App\Infrastructure\AI\RaceDocument\GenererModeleTool;
use App\Infrastructure\AI\RaceDocument\RaceDocumentTemplates;
use App\Infrastructure\AI\RaceDocument\ValeurChamp;
use App\Infrastructure\AI\Rag\DocumentCorpus;
use App\Tests\Double\TestMediaUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChampsModeleTool::class)]
#[CoversClass(GenererModeleTool::class)]
#[CoversClass(RaceDocumentTemplates::class)]
#[CoversClass(Template::class)]
final class RaceDocumentToolsTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../../../../Fixtures/modeles/md';

    private RaceDocumentTemplates $templates;

    protected function setUp(): void
    {
        $this->templates = new RaceDocumentTemplates(new DocumentCorpus(self::FIXTURES, TestMediaUrls::create()));
    }

    public function testFieldsOptionsAndNotesAreListedPerClause(): void
    {
        $text = (new ChampsModeleTool($this->templates))('AC test');

        self::assertStringStartsWith('AC type test – Avis de course type de test', $text);
        self::assertStringContainsString('[entete] En-tête', $text);
        self::assertStringContainsString('- champ entete#1 : nom de la compétition — « {{nom de la compétition}} »', $text);
        self::assertStringContainsString('- champ 1.2#1 : temps sur temps | temps sur distance (choix : temps sur temps / temps sur distance)', $text);
        self::assertStringContainsString('- option 4.2/grade 5 : « - (a) une licence {{type de licence}}. »', $text);
        self::assertStringContainsString('- option 4.3/2 : « Le score exclut les {{nombre}} plus mauvais scores. »', $text);
        self::assertStringContainsString('- indication : Supprimer si non utilisé.', $text);
        self::assertStringContainsString('texte fixe, gardées telles quelles sauf omission) : preambule, 1, 1.1, 4.', $text);
        self::assertStringNotContainsString('champ entete#3', $text, 'a {{…}} inside a note is not a field');
    }

    public function testGeneratedDocumentIsPublishable(): void
    {
        $text = (new GenererModeleTool($this->templates))(
            'ac-type-test',
            [new ValeurChamp('entete#1', 'Coupe de printemps'), new ValeurChamp('4.2#1', 'Club FFVoile'), new ValeurChamp('IC 9.9#1', 'x')],
            ['4.2 / Option grade 5'],
            ['plantes', '1.2'],
        );

        self::assertStringContainsString('Identifiants inconnus, ignorés : IC 9.9#1.', $text);
        self::assertStringContainsString('À compléter (2) : entete#2 dates ; 4.3#1 nombre.', $text);
        self::assertStringContainsString('Options non choisies, toutes gardées sous « [À CHOISIR] » : clauses 4.3.', $text);
        self::assertStringContainsString(<<<'MD'
            ````markdown
            # AVIS DE COURSE

            Coupe de printemps

            **[À COMPLÉTER : dates]**

            ## Préambule

            La mention [NP] dans une règle signifie qu’un bateau ne peut pas réclamer.

            ## 1 Règles

            **1.1** La compétition est régie par les règles telles que définies dans Les Règles de Course à la Voile.

            ## 4 Inscription

            **4.2**

            **4.2.1**

            - (a) une licence Club FFVoile.

            **4.2.2 Pour le bateau** :

            - le certificat de jauge.

            **4.3**

            **[À CHOISIR : garder une seule des options ci-dessous]**

            **Option 1** : Le score est le total des scores.

            **Option 2** : Le score exclut les **[À COMPLÉTER : nombre]** plus mauvais scores.
            ````
            MD, $text);
        self::assertStringNotContainsString('note-organisateur', $text);
        self::assertStringNotContainsString('Nettoyez', $text, 'omitted clause');
    }

    public function testChosenOptionDropsTheOthersAndTheirFields(): void
    {
        $text = (new GenererModeleTool($this->templates))('AC test', [new ValeurChamp('4.3#1', 'deux')], ['4.3/1', '4.2/grade 4 et supérieurs']);

        self::assertStringContainsString("**4.3** Le score est le total des scores.\n", $text);
        self::assertStringContainsString("**4.2.1**\n\n- (a) une licence compétition.", $text);
        self::assertStringNotContainsString('Option', $text);
        self::assertStringNotContainsString('type de licence', $text, 'field of a dropped option is not asked for');
    }

    public function testUnknownTemplateListsTheTemplates(): void
    {
        self::assertSame('Modèle inconnu : « IC type VL ». Modèles disponibles : AC type test.', (new ChampsModeleTool($this->templates))('IC type VL'));
    }
}
