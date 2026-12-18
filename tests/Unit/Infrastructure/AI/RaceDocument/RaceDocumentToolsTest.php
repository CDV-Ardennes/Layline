<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI\RaceDocument;

use App\Domain\Model\Conversation;
use App\Domain\RaceCourse\CoursePresets;
use App\Domain\RaceCourse\Shape;
use App\Domain\RaceDocument\Template;
use App\Infrastructure\AI\ConversationContext;
use App\Infrastructure\AI\RaceCourse\TracerParcoursTool;
use App\Infrastructure\AI\RaceDocument\ChampsModeleTool;
use App\Infrastructure\AI\RaceDocument\GenererModeleTool;
use App\Infrastructure\AI\RaceDocument\RaceDocumentTemplates;
use App\Infrastructure\AI\RaceDocument\ValeurChamp;
use App\Infrastructure\AI\Rag\DocumentCorpus;
use App\Tests\Double\InMemoryConversationRepository;
use App\Tests\Double\TestCourseDiagramUrls;
use App\Tests\Double\TestMediaUrls;
use App\Tests\Double\TestUsers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChampsModeleTool::class)]
#[CoversClass(GenererModeleTool::class)]
#[CoversClass(RaceDocumentTemplates::class)]
#[CoversClass(Template::class)]
#[CoversClass(TracerParcoursTool::class)]
final class RaceDocumentToolsTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../../../../Fixtures/modeles/md';

    private RaceDocumentTemplates $templates;
    private InMemoryConversationRepository $conversations;
    private ConversationContext $context;

    protected function setUp(): void
    {
        $this->templates = new RaceDocumentTemplates(new DocumentCorpus(self::FIXTURES, TestMediaUrls::create()));
        $this->conversations = new InMemoryConversationRepository();
        $this->context = new ConversationContext($this->conversations);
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
        $text = $this->generer()(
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
        $text = $this->generer()('AC test', [new ValeurChamp('4.3#1', 'deux')], ['4.3/1', '4.2/grade 4 et supérieurs']);

        self::assertStringContainsString("**4.3** Le score est le total des scores.\n", $text);
        self::assertStringContainsString("**4.2.1**\n\n- (a) une licence compétition.", $text);
        self::assertStringNotContainsString('Option', $text);
        self::assertStringNotContainsString('type de licence', $text, 'field of a dropped option is not asked for');
    }

    public function testUnknownTemplateListsTheTemplates(): void
    {
        self::assertSame('Modèle inconnu : « IC type VL ». Modèles disponibles : AC type test ; IC type test.', (new ChampsModeleTool($this->templates))('IC type VL'));
    }

    public function testTheDocumentIsKeptInTheConversationForItsPdf(): void
    {
        $conversation = $this->openConversation();

        $text = $this->generer()('AC test', [new ValeurChamp('Entete #1', 'Coupe de printemps')]);

        $document = $conversation->document('ac-type-test');
        self::assertNotNull($document);
        self::assertStringContainsString("````markdown\n".$document->markdown.'````', $text, 'the PDF is the document the model is asked to copy');
        self::assertSame('Avis de course', $document->type);
        self::assertSame('Coupe de printemps', $document->event);
        self::assertSame(1, $this->conversations->saves);
        self::assertStringContainsString('(en .md ou en PDF)', $text);
    }

    public function testDraftingAgainReplacesTheDocumentOfTheTemplate(): void
    {
        $conversation = $this->openConversation();

        $this->generer()('AC test', [new ValeurChamp('entete#1', 'Coupe de printemps')]);
        $this->generer()('AC test', [new ValeurChamp('entete#1', 'Coupe d’été')]);

        self::assertSame('Coupe d’été', $conversation->document('ac-type-test')?->event);
        $answer = $conversation->answer('Voici l’avis de course.');
        self::assertSame(['ac-type-test'], $answer->documents);
    }

    public function testACourseIsDrawnAndKeptInTheConversation(): void
    {
        $conversation = $this->openConversation();

        $text = $this->tracer()('L2', Shape::L, 2);

        self::assertStringContainsString('Ordre de passage : Départ – 1 – 2t/2b – 1 – Arrivée.', $text);
        self::assertStringContainsString('Marques à laisser à bâbord ; porte 2t/2b', $text);
        self::assertStringContainsString(\sprintf('![Parcours L2](/media/conversations/%s/parcours/l2.svg)', $conversation->id), $text);
        self::assertEquals(CoursePresets::build(Shape::L, 2), $conversation->course('L2'));
        self::assertSame(1, $this->conversations->saves);
    }

    public function testAWrongCourseIsExplainedToTheModel(): void
    {
        $this->openConversation();

        self::assertStringStartsWith('Marque inconnue « 7 » pour le parcours trapèze', $this->tracer()('T', Shape::Trapezoid, 1, ['1', '7']));
        self::assertSame(0, $this->conversations->saves);
    }

    public function testTheCoursesFillTheCourseAnnexOfTheSailingInstructions(): void
    {
        $conversation = $this->openConversation();
        $this->tracer()('L2', Shape::L, 2);
        $this->tracer()('Trapèze intérieur', Shape::Trapezoid, 1, ['1', '4', '1', '2', '3']);

        $text = $this->generer()('IC test', [new ValeurChamp('entete#1', 'Coupe de printemps')], parcours: ['L2', 'trapèze intérieur', 'W9']);

        self::assertStringContainsString('Parcours inconnus, ignorés : W9. Trace-les d’abord avec tracer_parcours.', $text);
        self::assertStringContainsString(<<<MD
            ## Annexe PARCOURS

            ### Parcours L2

            Au vent / sous le vent, arrivée sous le vent.

            ![Parcours L2](/media/conversations/{$conversation->id}/parcours/l2.svg)

            Ordre de passage : Départ – 1 – 2t/2b – 1 – Arrivée.

            Marques à laisser à bâbord ; porte 2t/2b : passer entre les marques et contourner l’une ou l’autre.

            ### Parcours Trapèze intérieur

            Trapèze.

            ![Parcours Trapèze intérieur](/media/conversations/{$conversation->id}/parcours/trapeze-interieur.svg)

            Ordre de passage : Départ – 1 – 4 – 1 – 2 – 3 – Arrivée.

            Marques à laisser à bâbord.

            Angles intérieurs : 1 : 60°, 2 : 120°, 3 : 120°.
            ````
            MD, $text);
        self::assertStringNotContainsString('description des parcours', $text);
        self::assertSame(['l2', 'trapeze-interieur'], array_keys($conversation->document('ic-type-test')?->courses() ?? []));
    }

    public function testANoticeOfRaceHasNoCourseAnnex(): void
    {
        $conversation = $this->openConversation();
        $this->tracer()('L2', Shape::L, 2);

        $text = $this->generer()('AC test', parcours: ['L2']);

        self::assertStringContainsString('Ce modèle n’a pas d’annexe PARCOURS : parcours ignorés.', $text);
        self::assertSame([], $conversation->document('ac-type-test')?->courses());
    }

    public function testOutsideAConversationNothingIsKept(): void
    {
        self::assertSame('Le tracé d’un parcours n’est possible que dans une conversation.', $this->tracer()('L2', Shape::L, 2));
        self::assertStringContainsString('````markdown', $this->generer()('AC test'));
        self::assertSame(0, $this->conversations->saves);
    }

    private function openConversation(): Conversation
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Rédige les IC.');
        $this->context->open($conversation);

        return $conversation;
    }

    private function generer(): GenererModeleTool
    {
        return new GenererModeleTool($this->templates, $this->context, TestCourseDiagramUrls::create());
    }

    private function tracer(): TracerParcoursTool
    {
        return new TracerParcoursTool($this->context, TestCourseDiagramUrls::create());
    }
}
