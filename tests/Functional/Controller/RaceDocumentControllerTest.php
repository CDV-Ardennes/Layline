<?php
declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Domain\Model\Conversation;
use App\Domain\Model\User;
use App\Domain\RaceCourse\Shape;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Repository\UserRepository;
use App\Infrastructure\AI\ConversationContext;
use App\Infrastructure\AI\RaceCourse\TracerParcoursTool;
use App\Infrastructure\AI\RaceDocument\GenererModeleTool;
use App\Infrastructure\AI\RaceDocument\ValeurChamp;
use App\Tests\Double\TestUsers;
use App\Tests\Support\FakeGotenberg;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The PDF of the drafted notices of race and sailing instructions, printed by Gotenberg (FakeGotenberg here).
 */
final class RaceDocumentControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private FakeGotenberg $gotenberg;
    private User $john;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->gotenberg = FakeGotenberg::replace(self::getContainer());
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->beginTransaction();
        $this->john = $this->user('john');
    }

    protected function tearDown(): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheSailingInstructionsArePrintedWithTheirCourses(): void
    {
        $conversation = $this->draftSailingInstructions();
        $this->client->loginUser($this->john);

        $this->client->request('GET', \sprintf('/conversations/%s/documents/ic-type-vl.pdf', $conversation->id));

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=ic-coupe-de-printemps.pdf');
        self::assertSame(FakeGotenberg::PDF, $this->client->getInternalResponse()->getContent());
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        $html = $this->gotenberg->files['index.html'];
        // every clause of the drafted document
        $markdown = (string) $conversation->document('ic-type-vl')?->markdown;
        preg_match_all('/^## (.+)$/m', $markdown, $headings);
        self::assertGreaterThan(20, \count($headings[1]));
        foreach ($headings[1] as $heading) {
            self::assertStringContainsString('<h2>'.htmlspecialchars($heading, \ENT_NOQUOTES).'</h2>', $html);
        }
        // the Annexe PARCOURS: a diagram and the rounding order of each course
        self::assertSame(3, substr_count($html, '<svg '));
        self::assertStringContainsString('Ordre de passage : Départ – 1 – 2t/2b – 1 – Arrivée.', $html);
        self::assertStringContainsString('Ordre de passage : Départ – 1 – 2t/2b – 1 – 2t/2b – 1 – Arrivée.', $html);
        self::assertStringContainsString('Ordre de passage : Départ – 1 – 4 – 1 – 2 – 3 – Arrivée.', $html);
        // nothing for Chromium to fetch
        self::assertStringNotContainsString('<img', $html);
        // what the organiser has yet to fill in stands out
        self::assertStringContainsString('<mark class="to-do"><strong>[À COMPLÉTER : Dates complètes]</strong></mark>', $html);
        // once, at the end of the document, not on every page
        self::assertSame(1, substr_count($html, 'Rédigé avec Layline'));
        self::assertStringNotContainsString('Layline', $this->gotenberg->files['footer.html']);

        self::assertStringContainsString('Coupe de printemps — Instructions de course', $this->gotenberg->files['header.html']);
        self::assertMatchesRegularExpression('#Version du \d{2}/\d{2}/\d{4} à \d{2}:\d{2}#', $this->gotenberg->files['footer.html']);
        self::assertStringContainsString('<span class="pageNumber"></span>/<span class="totalPages"></span>', $this->gotenberg->files['footer.html']);
    }

    public function testANoticeOfRaceIsPrintedWithoutDiagrams(): void
    {
        $conversation = $this->conversationOf($this->john);
        $this->draft($conversation, 'AC type VL simplifié', [new ValeurChamp('entete#1', 'Régate de ligue')]);
        $this->client->loginUser($this->john);

        $this->client->request('GET', \sprintf('/conversations/%s/documents/ac-type-vl-simplifie.pdf', $conversation->id));

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=ac-regate-de-ligue.pdf');
        self::assertStringNotContainsString('<svg', $this->gotenberg->files['index.html']);
        self::assertStringContainsString('Régate de ligue — Avis de course', $this->gotenberg->files['header.html']);
    }

    public function testThePdfIsTheLastVersionDrafted(): void
    {
        $conversation = $this->conversationOf($this->john);
        $this->draft($conversation, 'AC type VL simplifié', [new ValeurChamp('entete#1', 'Régate de ligue')]);
        $this->draft($conversation, 'AC type VL simplifié', [new ValeurChamp('entete#1', 'Régate de printemps')]);
        $this->client->loginUser($this->john);

        $this->client->request('GET', \sprintf('/conversations/%s/documents/ac-type-vl-simplifie.pdf', $conversation->id));

        self::assertStringContainsString('Régate de printemps', $this->gotenberg->files['index.html']);
        self::assertStringNotContainsString('Régate de ligue', $this->gotenberg->files['index.html']);
    }

    public function testThePdfOfSomeoneElseIsNotFound(): void
    {
        $conversation = $this->draftSailingInstructions();
        $this->client->loginUser($this->user('jane'));

        $this->client->request('GET', \sprintf('/conversations/%s/documents/ic-type-vl.pdf', $conversation->id));

        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->gotenberg->requests);
    }

    public function testAnAnonymousVisitorIsSentToTheLogin(): void
    {
        $conversation = $this->draftSailingInstructions();

        $this->client->request('GET', \sprintf('/conversations/%s/documents/ic-type-vl.pdf', $conversation->id));

        self::assertResponseRedirects('/login');
    }

    public function testADocumentNotDraftedIsNotFound(): void
    {
        $conversation = $this->draftSailingInstructions();
        $this->client->loginUser($this->john);

        $this->client->request('GET', \sprintf('/conversations/%s/documents/ic-type-habitable.pdf', $conversation->id));

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function failures(): iterable
    {
        yield 'Chromium fails' => [500];
        yield 'Gotenberg is down' => [0];
    }

    #[DataProvider('failures')]
    public function testWhenGotenbergFailsTheErrorIsSaid(int $status): void
    {
        $conversation = $this->draftSailingInstructions();
        $this->gotenberg->failWith($status);
        $this->client->loginUser($this->john);

        $this->client->request('GET', \sprintf('/conversations/%s/documents/ic-type-vl.pdf', $conversation->id));

        self::assertResponseStatusCodeSame(503);
        self::assertSame('Le PDF n’a pas pu être produit.', $this->client->getResponse()->getContent());
    }

    /**
     * An IC type VL with the courses L2, L3 and an inner trapezoid, drafted through the tools, as the model does.
     */
    private function draftSailingInstructions(): Conversation
    {
        $conversation = $this->conversationOf($this->john);
        $this->withContext($conversation, static function (TracerParcoursTool $tracer): void {
            $tracer('L2', Shape::L, 2);
            $tracer('L3', Shape::L, 3);
            $tracer('Trapèze intérieur', Shape::Trapezoid, 1, ['1', '4', '1', '2', '3']);
        });
        $this->draft($conversation, 'IC type VL', [new ValeurChamp('entete#1', 'Coupe de printemps')], ['L2', 'L3', 'Trapèze intérieur']);

        return $conversation;
    }

    /**
     * @param list<ValeurChamp> $values
     * @param list<string>      $courses
     */
    private function draft(Conversation $conversation, string $template, array $values, array $courses = []): void
    {
        $this->withContext($conversation, static function (TracerParcoursTool $tracer, GenererModeleTool $generer) use ($template, $values, $courses): void {
            $generer($template, $values, parcours: $courses);
        });
    }

    private function withContext(Conversation $conversation, \Closure $tools): void
    {
        $context = self::getContainer()->get(ConversationContext::class);
        $context->open($conversation);
        try {
            $tools(self::getContainer()->get(TracerParcoursTool::class), self::getContainer()->get(GenererModeleTool::class));
        } finally {
            $context->close();
        }
    }

    private function conversationOf(User $owner): Conversation
    {
        $conversation = new Conversation($owner);
        $conversation->ask('Rédige les IC de la Coupe de printemps.');
        self::getContainer()->get(ConversationRepository::class)->save($conversation);

        return $conversation;
    }

    private function user(string $name): User
    {
        $user = TestUsers::create($name);
        self::getContainer()->get(UserRepository::class)->save($user);

        return $user;
    }
}
