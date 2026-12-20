<?php
declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Domain\Model\Conversation;
use App\Domain\Model\Question;
use App\Domain\Model\QuestionKind;
use App\Domain\Model\QuestionSet;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Repository\UserRepository;
use App\Tests\Double\TestUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * « Partager »: a read-only snapshot of a feuille, by link.
 */
final class ShareControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private User $john;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Keep one kernel, hence one connection, so the transaction spans every request of the test
        $this->client->disableReboot();
        $this->em()->getConnection()->beginTransaction();
        self::mockTime('2026-12-18 09:00:00');
        $this->john = $this->user('john', 'John Doe');
    }

    protected function tearDown(): void
    {
        $this->em()->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheOwnerSharesTheFeuilleAndGetsTheSameLinkAgain(): void
    {
        $conversation = $this->conversation($this->john, 'Rule 10?', 'Port gives way to starboard.');
        $this->client->loginUser($this->john);

        $first = $this->share($conversation);
        self::assertResponseStatusCodeSame(201);
        self::assertMatchesRegularExpression('#^http://localhost/partage/[A-Za-z0-9_-]{43}$#', $first['url']);
        self::assertEquals(new \DateTimeImmutable('2027-01-17 09:00:00'), new \DateTimeImmutable($first['expiresAt']));
        self::assertFalse($first['behind']);
        self::assertFalse($first['expired']);

        $again = $this->share($conversation);
        self::assertResponseStatusCodeSame(200);
        self::assertSame($first['url'], $again['url']);
    }

    public function testTheSharedPageOpensWithoutLoginAndShowsTheFeuilleUpToTheShare(): void
    {
        $conversation = $this->conversation($this->john, 'Rule 10?', 'Port gives way to **starboard**. Sources : RCV 10');
        $this->client->loginUser($this->john);
        $url = $this->share($conversation)['url'];
        $this->logOut();

        $crawler = $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1.snapshot__title', 'Rule 10?');
        self::assertSelectorTextSame('.snapshot__byline', 'Partagée par John Doe le 18/12/2026 · lecture seule');
        self::assertStringNotContainsString('john@example.com', (string) $this->client->getResponse()->getContent());
        self::assertSame(['Rule 10?', 'Port gives way to **starboard**. Sources : RCV 10'], $crawler->filter('.sheet__entries .entry__body')->each(static fn ($e): string => trim($e->text())));
        // nothing can be sent, and the references open nothing
        self::assertSelectorNotExists('form.composer');
        self::assertSelectorNotExists('textarea');
        self::assertSelectorNotExists('dialog.reference');
        self::assertSelectorNotExists('.digest');
        self::assertSelectorExists('[data-controller="snapshot"][data-snapshot-references-value]');
        $references = json_decode((string) $crawler->filter('[data-controller="snapshot"]')->attr('data-snapshot-references-value'), true);
        self::assertIsArray($references);
        self::assertArrayHasKey('references', $references);
        self::assertSelectorTextContains('.snapshot__note', 'vérifiez toujours la règle citée');
        self::assertSelectorTextContains('a.snapshot__ask[href="/"]', 'Posez votre question à Layline');
    }

    public function testWithoutANameThePageOnlyGivesTheDate(): void
    {
        $jane = $this->user('jane');
        $conversation = $this->conversation($jane, 'Rule 10?', 'An answer.');
        $this->client->loginUser($jane);
        $url = $this->share($conversation)['url'];
        $this->logOut();

        $this->client->request('GET', $url);

        self::assertSelectorTextSame('.snapshot__byline', 'Partagée le 18/12/2026 · lecture seule');
        self::assertStringNotContainsString('jane@example.com', (string) $this->client->getResponse()->getContent());
    }

    public function testTheSharedPageIsNotIndexedNotCachedAndLeaksNoReferrer(): void
    {
        $conversation = $this->conversation($this->john, 'Rule 10?', 'An answer.');
        $this->client->loginUser($this->john);
        $url = $this->share($conversation)['url'];
        $this->logOut();

        $this->client->request('GET', $url);

        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSelectorExists('meta[name="robots"][content="noindex, nofollow"]');
        self::assertSelectorExists('meta[name="referrer"][content="no-referrer"]');
    }

    public function testTheLinkPreviewGivesTheTitleAndTheStartOfTheFirstQuestion(): void
    {
        $question = str_repeat('Un bateau touche une marque puis effectue un tour : est-ce suffisant ? ', 5);
        $conversation = $this->conversation($this->john, $question, 'An answer.', 'Toucher une marque');
        $this->client->loginUser($this->john);
        $url = $this->share($conversation)['url'];
        $this->logOut();

        $crawler = $this->client->request('GET', $url);

        self::assertSame('Toucher une marque', $crawler->filter('meta[property="og:title"]')->attr('content'));
        $description = (string) $crawler->filter('meta[property="og:description"]')->attr('content');
        self::assertStringStartsWith('Un bateau touche une marque', $description);
        self::assertStringEndsWith('…', $description);
        self::assertLessThanOrEqual(200, mb_strlen($description));
        self::assertSame('Layline', $crawler->filter('meta[property="og:site_name"]')->attr('content'));
        self::assertSame($url, $crawler->filter('meta[property="og:url"]')->attr('content'));
        self::assertMatchesRegularExpression('#^http://localhost/assets/images/voile-og-[^/]+\.png$#', (string) $crawler->filter('meta[property="og:image"]')->attr('content'));
        self::assertSelectorTextSame('title', 'Toucher une marque · Layline');
    }

    public function testWithoutTitleThePreviewGivesTheFirstQuestion(): void
    {
        $conversation = $this->conversation($this->john, 'Rule 10?', 'An answer.');
        $this->client->loginUser($this->john);
        $url = $this->share($conversation)['url'];
        $this->logOut();

        $crawler = $this->client->request('GET', $url);

        self::assertSame('Rule 10?', $crawler->filter('meta[property="og:title"]')->attr('content'));
        self::assertSame('Rule 10?', $crawler->filter('meta[property="og:description"]')->attr('content'));
    }

    public function testALaterQuestionStaysPrivateUntilTheShareIsUpdated(): void
    {
        $clock = self::mockTime('2026-12-18 09:00:00');
        $conversation = $this->conversation($this->john, 'Rule 10?', 'Port gives way to starboard.');
        $this->client->loginUser($this->john);
        $url = $this->share($conversation)['url'];

        // the conversation as a later request loads it
        $conversation = $this->conversations()->get($conversation->id);
        $clock->sleep(60);
        $conversation->ask('And rule 11?');
        $clock->sleep(60);
        $conversation->answer('Windward keeps clear.');
        $this->conversations()->save($conversation);

        $crawler = $this->client->request('GET', $url);
        self::assertCount(2, $crawler->filter('.sheet__entries > li'));
        self::assertStringNotContainsString('And rule 11?', (string) $this->client->getResponse()->getContent());

        // the owner's page offers to update the share
        $crawler = $this->client->request('GET', '/conversations/'.$conversation->id);
        self::assertSame('true', $crawler->filter('[data-controller="share"]')->attr('data-share-stale-value'));

        $updated = $this->update($conversation);
        self::assertResponseStatusCodeSame(200);
        self::assertSame($url, $updated['url']);
        self::assertFalse($updated['behind']);

        $crawler = $this->client->request('GET', $url);
        self::assertCount(4, $crawler->filter('.sheet__entries > li'));
        self::assertSelectorTextContains('.sheet__entries', 'And rule 11?');
        self::assertSelectorTextContains('.sheet__entries', 'Windward keeps clear.');
    }

    public function testAQuestionWaitingForItsAnswerIsNotShared(): void
    {
        $clock = self::mockTime('2026-12-18 09:00:00');
        $conversation = $this->conversation($this->john, 'Rule 10?', 'Port gives way to starboard.');
        $clock->sleep(60);
        $conversation->ask('And rule 11?');
        $this->conversations()->save($conversation);
        $this->client->loginUser($this->john);

        $url = $this->share($conversation)['url'];
        $this->logOut();

        $crawler = $this->client->request('GET', $url);
        self::assertCount(2, $crawler->filter('.sheet__entries > li'));
        self::assertStringNotContainsString('And rule 11?', (string) $this->client->getResponse()->getContent());
    }

    public function testAnUnansweredQuestionCardIsAPlainListOfItsQuestions(): void
    {
        $conversation = new Conversation($this->john);
        $conversation->ask('Rédige l’avis de course.');
        $conversation->answer('Quelques questions :', new QuestionSet([
            new Question('Nom de l’épreuve', null, QuestionKind::Text),
            new Question('Grade', null, QuestionKind::Single, ['5A', '5B', '5C']),
        ]));
        $this->conversations()->save($conversation);
        $this->client->loginUser($this->john);
        $url = $this->share($conversation)['url'];
        $this->logOut();

        $crawler = $this->client->request('GET', $url);

        self::assertSame(['Nom de l’épreuve', 'Grade'], $crawler->filter('.entry--questions ol.entry__questions > li')->each(static fn ($li): string => $li->text()));
        self::assertSelectorNotExists('[data-controller~="questions"]');
    }

    public function testTheDraftedDocumentsOfferNoPdf(): void
    {
        $conversation = new Conversation($this->john);
        $conversation->ask('Rédige les IC.');
        $conversation->draftDocument('ic-type-test', 'Instructions de course', null, '# IC');
        $conversation->answer("```markdown\n# IC\n```");
        $this->conversations()->save($conversation);
        $this->client->loginUser($this->john);
        $this->client->request('GET', '/conversations/'.$conversation->id);
        self::assertSelectorExists('.entry--assistant[data-documents]');
        $url = $this->share($conversation)['url'];
        $this->logOut();

        $this->client->request('GET', $url);

        self::assertSelectorExists('.entry--assistant');
        self::assertSelectorNotExists('[data-documents]');
    }

    public function testAnExpiredShareIsGoneUntilItIsUpdated(): void
    {
        $clock = self::mockTime('2026-12-18 09:00:00');
        $conversation = $this->conversation($this->john, 'Rule 10?', 'An answer.');
        $this->client->loginUser($this->john);
        $url = $this->share($conversation)['url'];

        $clock->sleep(30 * 86400);
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(410);
        self::assertSelectorTextSame('h1', 'Ce partage n’est plus disponible');
        self::assertStringNotContainsString('Rule 10?', (string) $this->client->getResponse()->getContent());
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        $crawler = $this->client->request('GET', '/conversations/'.$conversation->id);
        self::assertSame('true', $crawler->filter('[data-controller="share"]')->attr('data-share-stale-value'));

        // updating it brings the same link back for 30 days
        $updated = $this->update($conversation);
        self::assertSame($url, $updated['url']);
        self::assertEquals(new \DateTimeImmutable('2027-02-16 09:00:00'), new \DateTimeImmutable($updated['expiresAt']));
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
    }

    public function testDeletingTheFeuilleMakesItsLinkUnavailableAtOnce(): void
    {
        $conversation = $this->conversation($this->john, 'Rule 10?', 'An answer.');
        $this->client->loginUser($this->john);
        $url = $this->share($conversation)['url'];
        $crawler = $this->client->request('GET', '/conversations/'.$conversation->id);
        $token = (string) $crawler->filter('[data-controller="drawer"]')->attr('data-drawer-token-value');

        $this->client->request('DELETE', '/conversations/'.$conversation->id, server: ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM conversation_share'));

        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextSame('h1', 'Ce partage n’est plus disponible');
    }

    public function testAnUnknownLinkIsUnavailable(): void
    {
        $this->client->request('GET', '/partage/'.str_repeat('a', 43));

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextSame('h1', 'Ce partage n’est plus disponible');
    }

    public function testSomeoneElseCannotShareOrUpdateTheFeuille(): void
    {
        $conversation = $this->conversation($this->john, 'Rule 10?', 'An answer.');
        $jane = $this->user('jane');
        $this->client->loginUser($jane);
        $token = $this->csrfToken($this->conversation($jane, 'Her own?', 'An answer.'));

        $this->client->request('POST', '/conversations/'.$conversation->id.'/share', server: ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('PUT', '/conversations/'.$conversation->id.'/share', server: ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(0, (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM conversation_share'));
    }

    public function testSharingWithoutAValidCsrfTokenIsRefused(): void
    {
        $conversation = $this->conversation($this->john, 'Rule 10?', 'An answer.');
        $this->client->loginUser($this->john);

        $this->client->request('POST', '/conversations/'.$conversation->id.'/share', server: ['HTTP_X_CSRF_TOKEN' => 'forged']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('PUT', '/conversations/'.$conversation->id.'/share');
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM conversation_share'));
    }

    public function testAnAnonymousVisitorCannotShare(): void
    {
        $conversation = $this->conversation($this->john, 'Rule 10?', 'An answer.');

        $this->client->request('POST', '/conversations/'.$conversation->id.'/share', server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_X_CSRF_TOKEN' => 'any']);

        self::assertResponseStatusCodeSame(401);
    }

    public function testAFeuilleWithoutAnswerCannotBeShared(): void
    {
        $conversation = new Conversation($this->john);
        $conversation->ask('Rule 10?');
        $this->conversations()->save($conversation);
        $this->client->loginUser($this->john);
        $crawler = $this->client->request('GET', '/conversations/'.$conversation->id);
        // offered once the feuille has an answer
        self::assertSame('', $crawler->filter('[data-controller="share"]')->attr('hidden'));
        $token = (string) $crawler->filter('[data-controller="share"]')->attr('data-share-token-value');

        $this->client->request('POST', '/conversations/'.$conversation->id.'/share', server: ['HTTP_X_CSRF_TOKEN' => $token]);

        self::assertResponseStatusCodeSame(409);
    }

    public function testTheShareDialogWarnsBeforeTheFirstLink(): void
    {
        $conversation = $this->conversation($this->john, 'Rule 10?', 'An answer.');
        $this->client->loginUser($this->john);

        $crawler = $this->client->request('GET', '/conversations/'.$conversation->id);

        self::assertSelectorTextSame('.band__share-button', 'Partager');
        self::assertNull($crawler->filter('[data-controller="share"]')->attr('hidden'));
        self::assertNull($crawler->filter('[data-controller="share"]')->attr('data-share-link-value'));
        self::assertSelectorTextSame('dialog.share .share__warning', 'Toute personne ayant le lien pourra lire cette feuille, jusqu’à l’expiration du partage. Seule la suppression de la feuille y met fin avant. Vérifiez qu’elle ne contient pas de données personnelles (noms, numéros de voile…).');
        self::assertSelectorTextSame('dialog.share [data-share-target="intro"] button', 'Créer le lien');

        $url = $this->share($conversation)['url'];
        $crawler = $this->client->request('GET', '/conversations/'.$conversation->id);
        self::assertSame($url, $crawler->filter('[data-controller="share"]')->attr('data-share-link-value'));
        self::assertSame('false', $crawler->filter('[data-controller="share"]')->attr('data-share-stale-value'));
    }

    public function testTheHomePageOffersNoShare(): void
    {
        $this->client->loginUser($this->john);

        $this->client->request('GET', '/');

        self::assertSelectorNotExists('[data-controller="share"]');
    }

    /**
     * « Créer le lien ».
     *
     * @return array{url: string, expiresAt: string, expired: bool, behind: bool}
     */
    private function share(Conversation $conversation): array
    {
        return $this->send('POST', $conversation);
    }

    /**
     * « Mettre à jour le partage ».
     *
     * @return array{url: string, expiresAt: string, expired: bool, behind: bool}
     */
    private function update(Conversation $conversation): array
    {
        return $this->send('PUT', $conversation);
    }

    /**
     * @return array{url: string, expiresAt: string, expired: bool, behind: bool}
     */
    private function send(string $method, Conversation $conversation): array
    {
        $token = $this->csrfToken($conversation);
        $this->client->request($method, '/conversations/'.$conversation->id.'/share', server: [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $token,
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);
        self::assertResponseIsSuccessful();

        /** @var array{url: string, expiresAt: string, expired: bool, behind: bool} $state */
        $state = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $state;
    }

    /**
     * The token the page of the feuille gives « Partager ».
     */
    private function csrfToken(Conversation $conversation): string
    {
        $crawler = $this->client->request('GET', '/conversations/'.$conversation->id);

        return (string) $crawler->filter('[data-controller="share"]')->attr('data-share-token-value');
    }

    private function logOut(): void
    {
        $this->client->getCookieJar()->clear();
    }

    private function user(string $name, ?string $fullName = null): User
    {
        $user = TestUsers::create($name, $fullName);
        self::getContainer()->get(UserRepository::class)->save($user);

        return $user;
    }

    private function conversation(User $owner, string $question, string $answer, ?string $title = null): Conversation
    {
        $conversation = new Conversation($owner);
        $conversation->ask($question);
        $conversation->answer($answer);
        if (null !== $title) {
            $conversation->entitle($title);
        }
        $this->conversations()->save($conversation);

        return $conversation;
    }

    private function conversations(): ConversationRepository
    {
        return self::getContainer()->get(ConversationRepository::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
