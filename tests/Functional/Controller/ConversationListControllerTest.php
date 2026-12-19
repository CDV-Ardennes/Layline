<?php
declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Domain\Model\Conversation;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Repository\UserRepository;
use App\Tests\Double\TestUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

final class ConversationListControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private User $john;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Keep one kernel, hence one connection, so the transaction spans every request of the test
        $this->client->disableReboot();
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->beginTransaction();
        $this->john = $this->user('john');
    }

    protected function tearDown(): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheDrawerButtonIsForLoggedInUsersOnly(): void
    {
        $conversation = $this->conversation($this->john, 'Rule 10?');

        $this->client->request('GET', '/');
        self::assertSelectorNotExists('.band__drawer');
        self::assertSelectorNotExists('dialog.drawer');

        $this->client->loginUser($this->john);
        $this->client->request('GET', '/');
        self::assertSelectorTextSame('.band__drawer', 'Mes feuilles');
        self::assertSelectorExists('[data-controller="drawer"][data-drawer-url-value="/conversations"] dialog#drawer.drawer dialog.confirm');

        $this->client->request('GET', '/conversations/'.$conversation->id);
        self::assertSelectorExists('.band__drawer[aria-controls="drawer"]');
    }

    public function testAnAnonymousVisitorMustLogInToListTheConversations(): void
    {
        // fetched by the drawer: a 401, not a redirect to Coupée
        $this->client->request('GET', '/conversations', server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', '/conversations');
        self::assertResponseRedirects('/login');
    }

    public function testTheConversationsAreGroupedByDayTheMostRecentlyActiveFirst(): void
    {
        self::mockTime('2026-11-18 10:00:00 UTC');
        $lastMonth = $this->conversation($this->john, 'Last month?');
        self::mockTime('2026-12-12 10:00:00 UTC');
        $lastWeek = $this->conversation($this->john, 'Last week?');
        self::mockTime('2026-12-17 10:00:00 UTC');
        $yesterday = $this->conversation($this->john, 'Yesterday?');
        self::mockTime('2026-12-18 08:00:00 UTC');
        $today = $this->conversation($this->john, 'Today?', 'Place à la marque, engagé à l’intérieur');
        self::mockTime('2026-12-18 09:15:00 UTC');
        $lastWeek->ask('Again?');
        self::getContainer()->get(ConversationRepository::class)->save($lastWeek);
        self::mockTime('2026-12-18 10:00:00 UTC');

        $this->client->loginUser($this->john);
        $crawler = $this->client->request('GET', '/conversations', server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

        self::assertResponseIsSuccessful();
        self::assertSame(
            [
                ['today', 'Aujourd’hui', [['Last week?', '10:15'], ['Place à la marque, engagé à l’intérieur', '09:00']]],
                ['yesterday', 'Hier', [['Yesterday?', '17/12']]],
                ['older', 'Plus anciennes', [['Last month?', '18/11']]],
            ],
            $this->drawerGroups($crawler),
        );
        // the entries open their conversation, and the untitled ones show their first question
        self::assertSame(
            ['/conversations/'.$lastWeek->id, '/conversations/'.$today->id, '/conversations/'.$yesterday->id, '/conversations/'.$lastMonth->id],
            $crawler->filter('.drawer__link')->each(static fn (Crawler $a): string => (string) $a->attr('href')),
        );
        self::assertCount(3, $crawler->filter('.drawer__label--question'));
        self::assertSame('/conversations/'.$today->id, $crawler->filter('.drawer__delete')->eq(1)->attr('data-url'));
        self::assertSelectorNotExists('.drawer__more');
    }

    public function testTheLastSevenDaysHaveTheirGroup(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $this->conversation($this->john, 'Four days ago?');
        self::mockTime('2026-12-18 10:00:00');

        $this->client->loginUser($this->john);
        $crawler = $this->client->request('GET', '/conversations');

        self::assertSame([['week', '7 derniers jours', [['Four days ago?', '14/12']]]], $this->drawerGroups($crawler));
    }

    public function testSomeoneElsesConversationsNeverAppear(): void
    {
        $this->conversation($this->user('jane'), 'Jane’s question?');
        $this->conversation($this->john, 'John’s question?');

        $this->client->loginUser($this->john);
        $crawler = $this->client->request('GET', '/conversations');

        self::assertSame(['John’s question?'], $crawler->filter('.drawer__label')->each(static fn (Crawler $l): string => $l->text()));
    }

    public function testAUserWithoutConversationsIsToldSo(): void
    {
        $this->client->loginUser($this->john);
        $this->client->request('GET', '/conversations');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.drawer__empty', 'Aucune feuille pour l’instant.');
    }

    public function testTheListLoadsThirtyConversationsThenTheNextThirty(): void
    {
        $clock = self::mockTime('2026-12-18 08:00:00');
        for ($i = 1; $i <= 35; ++$i) {
            $this->conversation($this->john, \sprintf('Question %02d', $i));
            $clock->sleep(60);
        }

        $this->client->loginUser($this->john);
        $crawler = $this->client->request('GET', '/conversations');

        $labels = $crawler->filter('.drawer__label')->each(static fn (Crawler $l): string => $l->text());
        self::assertCount(30, $labels);
        self::assertSame(['Question 35', 'Question 06'], [$labels[0], $labels[29]]);
        self::assertSelectorTextSame('.drawer__more', 'Afficher plus');
        $next = (string) $crawler->filter('.drawer__more')->attr('data-url');
        self::assertSame('/conversations?page=2', $next);

        $crawler = $this->client->request('GET', $next);

        self::assertSame(
            ['Question 05', 'Question 04', 'Question 03', 'Question 02', 'Question 01'],
            $crawler->filter('.drawer__label')->each(static fn (Crawler $l): string => $l->text()),
        );
        // a group cut by the page: the drawer merges it into the same group above
        self::assertSame(['today'], $crawler->filter('.drawer__group')->each(static fn (Crawler $g): string => (string) $g->attr('data-group')));
        self::assertSelectorNotExists('.drawer__more');
        self::assertSelectorNotExists('.drawer__empty');
    }

    public function testAnInvalidPageIsNotFound(): void
    {
        $this->client->loginUser($this->john);
        $this->client->request('GET', '/conversations?page=0');

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheTitleNamesTheBrowserTab(): void
    {
        $titled = $this->conversation($this->john, 'Rule 18?', 'Place à la marque, engagé à l’intérieur');
        $untitled = $this->conversation($this->john, 'Rule 10?');
        $this->client->loginUser($this->john);

        $this->client->request('GET', '/conversations/'.$titled->id);
        self::assertPageTitleSame('Place à la marque, engagé à l’intérieur · Layline');

        // untitled: its first question
        $this->client->request('GET', '/conversations/'.$untitled->id);
        self::assertPageTitleSame('Rule 10? · Layline');

        $this->client->request('GET', '/');
        self::assertPageTitleSame('Layline');
    }

    public function testDeletingAConversationDeletesItAndItsMessagesForGood(): void
    {
        $conversation = $this->conversation($this->john, 'Rule 10?');
        $id = (string) $conversation->id;
        $this->client->loginUser($this->john);

        $this->client->request('DELETE', '/conversations/'.$id, server: ['HTTP_X_CSRF_TOKEN' => $this->deleteToken()]);

        self::assertResponseStatusCodeSame(204);
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM conversation WHERE id = ?', [$id]));
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM chat_message WHERE conversation_id = ?', [$id]));
        $this->client->request('GET', '/conversations/'.$id);
        self::assertResponseStatusCodeSame(404);
    }

    public function testDeletingSomeoneElsesConversationIsNotFound(): void
    {
        $janes = $this->conversation($this->user('jane'), 'Jane’s question?');
        $this->client->loginUser($this->john);

        $this->client->request('DELETE', '/conversations/'.$janes->id, server: ['HTTP_X_CSRF_TOKEN' => $this->deleteToken()]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT COUNT(*) FROM conversation WHERE id = ?', [(string) $janes->id]));
    }

    public function testDeletingWithoutAValidCsrfTokenIsRefused(): void
    {
        $conversation = $this->conversation($this->john, 'Rule 10?');
        $this->client->loginUser($this->john);
        $this->deleteToken();

        $this->client->request('DELETE', '/conversations/'.$conversation->id);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('DELETE', '/conversations/'.$conversation->id, server: ['HTTP_X_CSRF_TOKEN' => 'forged']);
        self::assertResponseStatusCodeSame(403);

        self::assertSame(1, (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT COUNT(*) FROM conversation WHERE id = ?', [(string) $conversation->id]));
    }

    public function testAnAnonymousVisitorCannotDelete(): void
    {
        $conversation = $this->conversation($this->john, 'Rule 10?');

        $this->client->request('DELETE', '/conversations/'.$conversation->id, server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_X_CSRF_TOKEN' => 'any']);

        self::assertResponseStatusCodeSame(401);
        self::assertSame(1, (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT COUNT(*) FROM conversation WHERE id = ?', [(string) $conversation->id]));
    }

    /**
     * The deletion token the page gives the drawer.
     */
    private function deleteToken(): string
    {
        $crawler = $this->client->request('GET', '/');

        return (string) $crawler->filter('[data-controller="drawer"]')->attr('data-drawer-token-value');
    }

    /**
     * @return list<array{string, string, list<array{string, string}>}> key, label, then label and time of each entry
     */
    private function drawerGroups(Crawler $crawler): array
    {
        return $crawler->filter('.drawer__group')->each(static fn (Crawler $group): array => [
            (string) $group->attr('data-group'),
            $group->filter('.drawer__heading')->text(),
            $group->filter('.drawer__entry')->each(static fn (Crawler $entry): array => [$entry->filter('.drawer__label')->text(), $entry->filter('time')->text()]),
        ]);
    }

    private function user(string $name): User
    {
        $user = TestUsers::create($name);
        self::getContainer()->get(UserRepository::class)->save($user);

        return $user;
    }

    /**
     * A conversation of the user, answered, with its title if given.
     */
    private function conversation(User $owner, string $question, ?string $title = null): Conversation
    {
        $conversation = new Conversation($owner);
        $conversation->ask($question);
        $conversation->answer('An answer.');
        if (null !== $title) {
            $conversation->entitle($title);
        }
        self::getContainer()->get(ConversationRepository::class)->save($conversation);

        return $conversation;
    }
}
