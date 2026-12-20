<?php
declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Application\Chat\Message\GenerateDigest;
use App\Domain\Model\Conversation;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Repository\UserRepository;
use App\Tests\Double\TestUsers;
use App\Tests\Support\FakeGotenberg;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * « Résumé de la feuille (PDF) »: asked for, written in the background, then printed by Gotenberg (FakeGotenberg here).
 */
final class DigestControllerTest extends WebTestCase
{
    private const string DIGEST = <<<'MD'
        ## Situation

        Jaune, engagé à l’intérieur, entre dans la zone avec bleu.

        ## Conclusions

        Bleu doit la place à la marque à jaune.

        ## Règles et cas cités

        - RCV 18.2(b) : place à la marque d’un bateau engagé à l’intérieur.

        ![pavillon](/media/rcv-2025-2028/signaux-de-course/flag.gif)

        <script>alert(1)</script>
        MD;

    private KernelBrowser $client;
    private FakeGotenberg $gotenberg;
    private User $john;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Keep one kernel, hence one connection, so the transaction spans every request of the test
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

    public function testAskingForTheSummaryQueuesIt(): void
    {
        $conversation = $this->answeredConversation();
        $this->client->loginUser($this->john);

        $this->client->request('POST', \sprintf('/conversations/%s/digest', $conversation->id));

        self::assertResponseStatusCodeSame(202);
        $sent = $this->asyncTransport()->getSent();
        self::assertCount(1, $sent);
        $message = $sent[0]->getMessage();
        self::assertInstanceOf(GenerateDigest::class, $message);
        self::assertSame((string) $conversation->id, $message->conversationId);
    }

    public function testASummaryCoveringTheWholeConversationIsOfferedAtOnce(): void
    {
        $conversation = $this->answeredConversation(self::DIGEST);
        $this->client->loginUser($this->john);

        $this->client->request('POST', \sprintf('/conversations/%s/digest', $conversation->id));

        self::assertResponseIsSuccessful();
        self::assertSame(['url' => \sprintf('/conversations/%s/digest.pdf', $conversation->id)], $this->json());
        self::assertCount(0, $this->asyncTransport()->getSent());
    }

    public function testAStaleSummaryIsWrittenAgain(): void
    {
        $conversation = $this->answeredConversation(self::DIGEST);
        $conversation->ask('Et si bleu était à l’intérieur ?');
        $conversation->answer('Alors jaune doit la place.');
        self::getContainer()->get(ConversationRepository::class)->save($conversation);
        $this->client->loginUser($this->john);

        $this->client->request('POST', \sprintf('/conversations/%s/digest', $conversation->id));

        self::assertResponseStatusCodeSame(202);
        self::assertCount(1, $this->asyncTransport()->getSent());
    }

    public function testAConversationAwaitingItsAnswerCantBeSummarised(): void
    {
        $conversation = $this->answeredConversation();
        $conversation->ask('Et si bleu était à l’intérieur ?');
        self::getContainer()->get(ConversationRepository::class)->save($conversation);
        $this->client->loginUser($this->john);

        $this->client->request('POST', \sprintf('/conversations/%s/digest', $conversation->id));

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['message' => 'La feuille pourra être résumée une fois la réponse rédigée.'], $this->json());
        self::assertCount(0, $this->asyncTransport()->getSent());
    }

    public function testTheSummaryOfSomeoneElseCantBeAskedFor(): void
    {
        $conversation = $this->answeredConversation();
        $this->client->loginUser($this->user('jane'));

        $this->client->request('POST', \sprintf('/conversations/%s/digest', $conversation->id));

        self::assertResponseStatusCodeSame(404);
        self::assertCount(0, $this->asyncTransport()->getSent());
    }

    public function testTheSummaryIsPrinted(): void
    {
        $conversation = $this->answeredConversation(self::DIGEST);
        $conversation->entitle('Place à la marque, engagé à l’intérieur');
        self::getContainer()->get(ConversationRepository::class)->save($conversation);
        $this->client->loginUser($this->john);

        $this->client->request('GET', \sprintf('/conversations/%s/digest.pdf', $conversation->id));

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=resume-place-a-la-marque-engage-a-l-interieur.pdf');
        self::assertSame(FakeGotenberg::PDF, $this->client->getInternalResponse()->getContent());
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        $html = $this->gotenberg->files['index.html'];
        self::assertStringContainsString('<h1>Place à la marque, engagé à l’intérieur</h1>', $html);
        self::assertStringContainsString('<h2>Situation</h2>', $html);
        self::assertStringContainsString('<h2>Conclusions</h2>', $html);
        self::assertStringContainsString('<h2>Règles et cas cités</h2>', $html);
        self::assertStringContainsString('RCV 18.2(b) : place à la marque d’un bateau engagé à l’intérieur.', $html);
        // what the model wrote is text only: nothing for Chromium to fetch or to run
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<script>', $html);
        // a model wrote it: once, at the end
        self::assertSame(1, substr_count($html, 'vérifiez les règles citées avant de décider'));

        self::assertStringContainsString('Résumé — Place à la marque, engagé à l’intérieur', $this->gotenberg->files['header.html']);
        self::assertMatchesRegularExpression('#À jour au \d{2}/\d{2}/\d{4} à \d{2}:\d{2}#', $this->gotenberg->files['footer.html']);
        self::assertStringContainsString('<span class="pageNumber"></span>/<span class="totalPages"></span>', $this->gotenberg->files['footer.html']);
    }

    public function testAnUntitledConversationIsNamedByItsFirstQuestion(): void
    {
        $conversation = $this->answeredConversation(self::DIGEST);
        $this->client->loginUser($this->john);

        $this->client->request('GET', \sprintf('/conversations/%s/digest.pdf', $conversation->id));

        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=resume-jaune-engage-a-l-interieur-a-t-il-droit-a-la-place-a-la-marque.pdf');
    }

    public function testWithoutASummaryThereIsNoPdf(): void
    {
        $conversation = $this->answeredConversation();
        $this->client->loginUser($this->john);

        $this->client->request('GET', \sprintf('/conversations/%s/digest.pdf', $conversation->id));

        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->gotenberg->requests);
    }

    public function testThePdfOfSomeoneElseIsNotFound(): void
    {
        $conversation = $this->answeredConversation(self::DIGEST);
        $this->client->loginUser($this->user('jane'));

        $this->client->request('GET', \sprintf('/conversations/%s/digest.pdf', $conversation->id));

        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->gotenberg->requests);
    }

    public function testAnAnonymousVisitorIsSentToTheLogin(): void
    {
        $conversation = $this->answeredConversation(self::DIGEST);

        $this->client->request('GET', \sprintf('/conversations/%s/digest.pdf', $conversation->id));

        self::assertResponseRedirects('/login');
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
        $conversation = $this->answeredConversation(self::DIGEST);
        $this->gotenberg->failWith($status);
        $this->client->loginUser($this->john);

        $this->client->request('GET', \sprintf('/conversations/%s/digest.pdf', $conversation->id));

        self::assertResponseStatusCodeSame(503);
        self::assertSame('Le PDF n’a pas pu être produit.', $this->client->getResponse()->getContent());
    }

    private function answeredConversation(?string $digest = null): Conversation
    {
        $conversation = new Conversation($this->john);
        $conversation->ask('Jaune, engagé à l’intérieur, a-t-il droit à la place à la marque ?');
        $conversation->answer('Oui : règle 18.2(b). Sources : RCV 18.2(b)');
        if (null !== $digest) {
            $conversation->digest($digest, $conversation->lastMessageAt);
        }
        self::getContainer()->get(ConversationRepository::class)->save($conversation);

        return $conversation;
    }

    /**
     * @return array<mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private function asyncTransport(): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }

    private function user(string $name): User
    {
        $user = TestUsers::create($name);
        self::getContainer()->get(UserRepository::class)->save($user);

        return $user;
    }
}
