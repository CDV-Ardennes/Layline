<?php
declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Domain\Repository\UserRepository;
use App\Tests\Double\TestUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The references read from the real books of data/.
 */
final class ReferenceControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Keep one kernel, hence one connection, so the transaction spans every request of the test
        $this->client->disableReboot();
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->beginTransaction();
        $user = TestUsers::create();
        self::getContainer()->get(UserRepository::class)->save($user);
        $this->client->loginUser($user);
    }

    protected function tearDown(): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testAParagraphShowsItsBreadcrumbTheLeadInOfItsParentAndNothingElseOfTheRule(): void
    {
        $crawler = $this->show('rcv-18.2(a)(1)');

        self::assertSame(['18 Place à la marque', '18.2 Donner la place à la marque'], $crawler->filter('.reference__crumbs li')->each(static fn (Crawler $li): string => $li->text()));
        self::assertSelectorTextSame('.reference__title', 'RCV 18.2(a)(1)');
        self::assertSelectorTextSame('.reference__lead', '(a) Quand le premier de deux bateaux atteint la zone,');
        self::assertCount(1, $crawler->filter('.reference__block'));
        self::assertSelectorTextContains('.reference__block', '(1) si les bateaux sont engagés, le bateau à l’extérieur');
        $text = $crawler->filter('.reference__text')->text();
        self::assertStringNotContainsString('(2) si les bateaux ne sont pas', $text);
        self::assertStringNotContainsString('Cas 12', $text);
        self::assertStringNotContainsString('Virer de bord dans la zone', $text);
    }

    public function testTheDefinedTermsOfTheOfficialTextOpenTheirDefinition(): void
    {
        $crawler = $this->show('rcv-18.2(a)(1)');

        $zone = $crawler->filter('.reference__lead a.term');
        self::assertSame('zone,', $zone->text());
        self::assertSame('def-zone', $zone->attr('data-reference'));
        self::assertSame('/references/def-zone', $zone->attr('href'));
        self::assertSame('def-route-libre-derriere-et-route-libre-devant-engagement', $crawler->filter('.reference__block a.term')->first()->attr('data-reference'));

        $definition = $this->show('def-zone');
        self::assertSelectorTextSame('.reference__title', 'Zone');
        self::assertStringStartsWith('L’espace autour d’une marque', $definition->filter('.reference__block')->text());
        // its own term does not open itself again
        self::assertCount(0, $definition->filter('a.term[data-reference="def-zone"]'));
    }

    public function testAWholeRuleListsItsSubRules(): void
    {
        $crawler = $this->show('rcv-18');

        self::assertSelectorTextSame('.reference__title', 'RCV 18 Place à la marque');
        self::assertCount(0, $crawler->filter('.reference__block'));
        self::assertSame(
            ['rcv-18.1', 'rcv-18.2', 'rcv-18.3', 'rcv-18.4'],
            $crawler->filter('.reference__children a')->each(static fn (Crawler $a): string => (string) $a->attr('data-reference')),
        );
        self::assertSelectorTextSame('.reference__children li:first-child', '18.1 Quand la règle 18 s’applique');
    }

    public function testARuleWithoutSubRulesShowsItsText(): void
    {
        $crawler = $this->show('rcv-10');

        self::assertSelectorTextSame('.reference__title', 'RCV 10 Sur des bords opposés');
        self::assertSame('Quand des bateaux sont sur des bords opposés, un bateau bâbord doit se maintenir à l’écart d’un bateau tribord.', $crawler->filter('.reference__block')->text());
        self::assertSelectorNotExists('.reference__children');
    }

    public function testACaseShowsItsSummaryOnly(): void
    {
        $crawler = $this->show('cas-2');

        self::assertSelectorTextSame('.reference__title', 'Cas 2');
        self::assertCount(1, $crawler->filter('.reference__block'));
        self::assertStringStartsWith('Ce cas traite d’une situation entre deux bateaux', $crawler->filter('.reference__block')->text());
        self::assertSelectorNotExists('.reference__text table');
        self::assertSelectorNotExists('.reference__text img');
    }

    public function testADocumentSectionShowsThatSectionOnly(): void
    {
        $crawler = $this->show('manuel-du-juge-F.4.8');

        self::assertSelectorTextSame('.reference__title', 'Manuel du juge F.4.8 Ouï-dire et témoignage écrit, règle 63.4(b)');
        self::assertStringContainsString('témoignage par ouï-dire', $crawler->filter('.reference__block')->text());
        self::assertStringNotContainsString('F.4.9', $crawler->filter('.reference__text')->text());
    }

    public function testAnItalicFormOfADefinedTermShowsItsDefinition(): void
    {
        // *engagés* opens « Route libre derrière et route libre devant ; engagement »
        $key = $this->index()['terms']['engagés'];

        $this->show($key);
        self::assertSelectorTextSame('.reference__title', 'Route libre derrière et route libre devant ; engagement');
    }

    public function testAnUnknownReferenceIsNotFound(): void
    {
        $this->client->request('GET', '/references/rcv-99.9');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/references/cas-999');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheIndexListsEveryExistingReference(): void
    {
        $index = $this->index();

        self::assertSame('RCV 18.2(a)(1)', $index['references']['rcv-18.2(a)(1)']);
        self::assertSame('RCV 10', $index['references']['rcv-10']);
        self::assertSame('Annexe C2.3', $index['references']['rcv-C2.3']);
        self::assertSame('Annexe P', $index['references']['rcv-annexe-p']);
        self::assertSame('Cas 2', $index['references']['cas-2']);
        self::assertSame('Manuel du juge F.4.8', $index['references']['manuel-du-juge-F.4.8']);
        self::assertSame('manuel-du-juge-F.4.8', $index['sections']['manuel-du-juge']['f.4.8']);
        self::assertSame('ic-type-vl', $index['documents']['ic type vl']);
        self::assertSame('def-zone', $index['terms']['zone']);
        self::assertArrayNotHasKey('rcv-99.9', $index['references']);
        self::assertArrayNotHasKey('cas-999', $index['references']);
    }

    public function testTheTextsAreKeptByTheBrowserOfTheUserOnly(): void
    {
        $this->client->request('GET', '/references/rcv-10');

        $cacheControl = (string) $this->client->getResponse()->headers->get('Cache-Control');
        self::assertStringContainsString('private', $cacheControl);
        self::assertStringContainsString('max-age=3600', $cacheControl);
        $etag = (string) $this->client->getResponse()->getEtag();
        self::assertNotSame('', $etag);

        $this->client->request('GET', '/references/rcv-10', server: ['HTTP_IF_NONE_MATCH' => $etag]);
        self::assertResponseStatusCodeSame(304);
    }

    public function testTheReferencesNeedALogin(): void
    {
        $this->client->restart();
        $this->client->disableReboot();

        // fetched by the page: a 401, not a redirect to Coupée
        $this->client->request('GET', '/references', server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(401);
        $this->client->request('GET', '/references/rcv-10', server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', '/references/rcv-10');
        self::assertResponseRedirects('/login');
    }

    public function testThePageOfALoggedInUserHasThePopover(): void
    {
        $this->client->request('GET', '/');

        self::assertSelectorExists('main[data-controller~="chat"][data-controller~="reference"][data-chat-references-url-value="/references"][data-reference-url-value="/references"]');
        self::assertSelectorExists('dialog.reference[aria-labelledby="reference-title"] .reference__close[aria-label="Fermer"]');
        self::assertSelectorTextSame('.reference__back[hidden]', 'Retour');

        $this->client->restart();
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('dialog.reference');
    }

    private function show(string $key): Crawler
    {
        $crawler = $this->client->request('GET', '/references/'.rawurlencode($key), server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * @return array{references: array<string, string>, documents: array<string, string>, sections: array<string, array<string, string>>, terms: array<string, string>}
     */
    private function index(): array
    {
        $this->client->request('GET', '/references', server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');

        /* @var array{references: array<string, string>, documents: array<string, string>, sections: array<string, array<string, string>>, terms: array<string, string>} */
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
