<?php
declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Application\Chat\Message\GenerateAnswer;
use App\Domain\Model\Conversation;
use App\Domain\Model\Question;
use App\Domain\Model\QuestionKind;
use App\Domain\Model\QuestionSet;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Id\ConversationId;
use App\Tests\Double\TestUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class ChatControllerTest extends WebTestCase
{
    /** the subscriber cookie that the Mercure hub reads (config/packages/mercure.yaml) */
    private const string MERCURE_COOKIE = '__Secure-mercure_access_token';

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

    public function testTheHomePageAndItsFormArePublic(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-controller~="chat"][data-chat-authenticated-value="false"][data-chat-login-url-value="/login"]');
        self::assertCount(0, $crawler->filter('.entry'));
        self::assertCount(4, $crawler->filter('.home__role'));
        self::assertCount(1, $crawler->filter('.home form.composer textarea'));
        self::assertSelectorTextSame('.band__login', 'Se connecter');
        // the firewall is lazy: an anonymous visit opens no session
        self::assertResponseNotHasHeader('Set-Cookie');
    }

    public function testTheHomePageShowsWhoIsLoggedIn(): void
    {
        $this->client->loginUser($this->john);

        $this->client->request('GET', '/');

        self::assertSelectorExists('[data-chat-authenticated-value="true"]');
        self::assertSelectorTextSame('.band__user', 'john@example.com');
        self::assertSelectorExists('form[action^="/logout"] button.band__logout');
    }

    public function testAnAnonymousVisitorMustLogInToAsk(): void
    {
        $this->postJson('/conversations', ['question' => 'What is rule 10?']);

        // a 401, not a redirect that fetch() would follow to Coupée
        self::assertResponseStatusCodeSame(401);
        self::assertSame(['login' => '/login'], json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR));
        self::assertCount(0, $this->asyncTransport()->getSent());
    }

    public function testAnAnonymousVisitorOfAConversationIsSentToTheLogin(): void
    {
        $conversation = $this->conversationOf($this->john);

        $this->client->request('GET', \sprintf('/conversations/%s', $conversation->id));

        self::assertResponseRedirects('/login');
    }

    public function testAskingAFirstQuestionStartsAConversationAndQueuesTheAnswer(): void
    {
        $this->client->loginUser($this->john);

        $this->postJson('/conversations', ['question' => 'What is rule 10?']);

        self::assertResponseStatusCodeSame(202);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('What is rule 10?', $data['message']['content']);
        self::assertSame('conversations/'.$data['conversation'], $data['topic']);
        self::assertSame('/conversations/'.$data['conversation'], $data['url']);

        $conversation = $this->conversations()->get(new ConversationId($data['conversation']));
        self::assertTrue($conversation->isAwaitingAnswer());
        self::assertTrue($conversation->isOwnedBy($this->john));
        // the updates are private: the browser subscribes with this cookie
        self::assertResponseHasCookie(self::MERCURE_COOKIE, '/.well-known/mercure');

        $sent = $this->asyncTransport()->getSent();
        self::assertCount(1, $sent);
        self::assertEquals(new GenerateAnswer($data['conversation']), $sent[0]->getMessage());
    }

    public function testAskingAFollowUpQuestion(): void
    {
        $conversation = $this->conversationOf($this->john);
        $this->client->loginUser($this->john);

        $this->postJson(\sprintf('/conversations/%s/messages', $conversation->id), ['question' => 'And rule 11?']);

        self::assertResponseStatusCodeSame(202);
        self::assertCount(1, $this->asyncTransport()->getSent());
    }

    public function testABlankQuestionIsRejected(): void
    {
        $this->client->loginUser($this->john);

        $this->postJson('/conversations', ['question' => '   ']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(0, $this->asyncTransport()->getSent());
    }

    public function testAnUnknownConversationIsNotFound(): void
    {
        $this->client->loginUser($this->john);

        $this->postJson(\sprintf('/conversations/%s/messages', ConversationId::create()), ['question' => 'What is rule 10?']);
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', \sprintf('/conversations/%s', ConversationId::create()));
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheConversationOfSomeoneElseIsNotFound(): void
    {
        $conversation = $this->conversationOf($this->john);
        $this->client->loginUser($this->user('jane'));

        $this->client->request('GET', \sprintf('/conversations/%s', $conversation->id));
        self::assertResponseStatusCodeSame(404);

        $this->postJson(\sprintf('/conversations/%s/messages', $conversation->id), ['question' => 'And rule 11?']);
        self::assertResponseStatusCodeSame(404);
        self::assertCount(0, $this->asyncTransport()->getSent());
        self::assertCount(2, $conversation->history());
    }

    public function testAConversationPageShowsItsHistory(): void
    {
        $conversation = $this->conversationOf($this->john);
        $this->client->loginUser($this->john);

        $crawler = $this->client->request('GET', \sprintf('/conversations/%s', $conversation->id));

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['What is rule 10?', 'Port gives way to starboard.'],
            $crawler->filter('.entry__body')->each(static fn ($node) => $node->text()),
        );
        self::assertSelectorExists(\sprintf('[data-chat-topic-value="conversations/%s"]', $conversation->id));
        self::assertResponseHasCookie(self::MERCURE_COOKIE, '/.well-known/mercure');
    }

    public function testAnAnswerOffersThePdfOfTheDocumentsDraftedForIt(): void
    {
        $conversation = new Conversation($this->john);
        $conversation->ask('Rédige les IC.');
        $conversation->draftDocument('ic-type-vl', 'Instructions de course', null, "# IC\n");
        $conversation->answer("Voici les IC.\n\n```markdown\n# IC\n```");
        $this->conversations()->save($conversation);
        $this->client->loginUser($this->john);

        $crawler = $this->client->request('GET', \sprintf('/conversations/%s', $conversation->id));

        self::assertSame(
            [null, \sprintf('["\\/conversations\\/%s\\/documents\\/ic-type-vl.pdf"]', $conversation->id)],
            $crawler->filter('.entry')->each(static fn ($node) => $node->attr('data-documents')),
        );
    }

    public function testAnAnsweredConversationOffersItsSummary(): void
    {
        $conversation = $this->conversationOf($this->john);
        $this->client->loginUser($this->john);

        $crawler = $this->client->request('GET', \sprintf('/conversations/%s', $conversation->id));

        $digest = $crawler->filter('.sheet [data-controller="digest"]');
        self::assertCount(1, $digest);
        self::assertNull($digest->attr('hidden'));
        self::assertSame(\sprintf('/conversations/%s/digest', $conversation->id), $digest->attr('data-digest-url-value'));
        self::assertSame('true', $digest->attr('data-digest-answered-value'));
        self::assertSame('false', $digest->attr('data-digest-busy-value'));
        self::assertSame('Résumé de la feuille (PDF)', $digest->filter('button')->text());
        // under the last answer, above the composer
        self::assertCount(1, $crawler->filter('.sheet__entries + [data-controller="digest"]'));
    }

    public function testAConversationWithoutAnswerDoesNotOfferItsSummaryYet(): void
    {
        $conversation = new Conversation($this->john);
        $conversation->ask('What is rule 10?');
        $this->conversations()->save($conversation);
        $this->client->loginUser($this->john);

        $crawler = $this->client->request('GET', \sprintf('/conversations/%s', $conversation->id));

        $digest = $crawler->filter('[data-controller="digest"]');
        self::assertNotNull($digest->attr('hidden'));
        self::assertSame('false', $digest->attr('data-digest-answered-value'));
    }

    public function testThePageOfANewConversationLearnsWhereToAskForItsSummary(): void
    {
        $this->client->loginUser($this->john);

        $crawler = $this->client->request('GET', '/');

        $digest = $crawler->filter('[data-controller="digest"]');
        self::assertNotNull($digest->attr('hidden'));
        self::assertNull($digest->attr('data-digest-url-value'));
        // the first answer and the conversation created by the first question show it (chat_controller)
        self::assertStringContainsString('chat:started@window->digest#start', (string) $digest->attr('data-action'));
        self::assertStringContainsString('chat:answered@window->digest#answer', (string) $digest->attr('data-action'));
    }

    public function testAPendingQuestionCardIsShownAgainAndTheComposerWaitsForIt(): void
    {
        $conversation = $this->cardOf($this->john);
        $this->client->loginUser($this->john);

        $crawler = $this->client->request('GET', \sprintf('/conversations/%s', $conversation->id));

        self::assertResponseIsSuccessful();
        $card = $crawler->filter('.entry--questions [data-controller="questions"]');
        self::assertCount(1, $card);
        self::assertSame(self::card()->toArray(), json_decode((string) $card->attr('data-questions-set-value'), true, flags: \JSON_THROW_ON_ERROR));
        self::assertSelectorTextSame('.entry--questions .entry__kind', 'Questions');
        self::assertSelectorExists('.composer textarea[disabled]');
        self::assertSelectorExists('.composer button[type="submit"][disabled]');
        // the summary waits too
        self::assertSelectorExists('[data-controller="digest"][hidden][data-digest-busy-value="true"]');
        self::assertSelectorExists(\sprintf('[data-chat-answer-url-value="/conversations/%s/answers"]', $conversation->id));
        self::assertSelectorExists('[data-action~="questions:answered->chat#answerQuestions"]');
    }

    public function testAnAnsweredCardIsShownAsItsRecap(): void
    {
        $conversation = $this->cardOf($this->john);
        $conversation->answerQuestions(['tribord', null], generateNow: true);
        $conversation->answer('Bleu, bâbord, devait se maintenir à l’écart (RCV 10).');
        $this->conversations()->save($conversation);
        $this->client->loginUser($this->john);

        $crawler = $this->client->request('GET', \sprintf('/conversations/%s', $conversation->id));

        self::assertSelectorNotExists('[data-controller="questions"]');
        self::assertSelectorTextSame('.entry--questions .entry__collapsed', '2 questions');
        self::assertSame(
            [['Bord du bateau jaune', 'tribord'], ['Engagés', 'Sans réponse']],
            $crawler->filter('.entry--user .recap > div')->each(static fn ($row) => [$row->filter('dt')->text(), $row->filter('dd')->text()]),
        );
        self::assertSelectorTextSame('.entry--user .recap__generate', 'Générer maintenant');
        self::assertSelectorNotExists('.composer textarea[disabled]');
    }

    public function testAnsweringACardSendsTheAnswersAsOneMessage(): void
    {
        $conversation = $this->cardOf($this->john);
        $this->client->loginUser($this->john);

        $this->postJson(\sprintf('/conversations/%s/answers', $conversation->id), ['answers' => ['tribord', 'Je ne sais pas']]);

        self::assertResponseStatusCodeSame(202);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame("Réponses :\n- Bord du bateau jaune : tribord\n- Engagés : Je ne sais pas", $data['message']['content']);
        self::assertSame([['question' => 'Bord du bateau jaune', 'answer' => 'tribord'], ['question' => 'Engagés', 'answer' => 'Je ne sais pas']], $data['message']['answers']);
        self::assertTrue($this->conversations()->get($conversation->id)->isAwaitingAnswer());
        $sent = $this->asyncTransport()->getSent();
        self::assertCount(1, $sent);
        self::assertEquals(new GenerateAnswer((string) $conversation->id), $sent[0]->getMessage());
    }

    public function testGeneratingNowSendsTheAnswersGivenSoFar(): void
    {
        $conversation = $this->cardOf($this->john);
        $this->client->loginUser($this->john);

        $this->postJson(\sprintf('/conversations/%s/answers', $conversation->id), ['answers' => [null, 'oui'], 'generateNow' => true]);

        self::assertResponseStatusCodeSame(202);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame("Réponses :\n- Engagés : oui\n".Conversation::GENERATE_NOW, $data['message']['content']);
        self::assertCount(1, $this->asyncTransport()->getSent());
    }

    public function testAnsweringNeedsAPendingCardAndAnAnswerPerQuestion(): void
    {
        $this->client->loginUser($this->john);

        $this->postJson(\sprintf('/conversations/%s/answers', $this->conversationOf($this->john)->id), ['answers' => ['tribord']]);
        self::assertResponseStatusCodeSame(422);

        $this->postJson(\sprintf('/conversations/%s/answers', $this->cardOf($this->john)->id), ['answers' => ['tribord']]);
        self::assertResponseStatusCodeSame(422);

        self::assertCount(0, $this->asyncTransport()->getSent());
    }

    public function testTheCardOfSomeoneElseCannotBeAnswered(): void
    {
        $conversation = $this->cardOf($this->john);
        $this->client->loginUser($this->user('jane'));

        $this->postJson(\sprintf('/conversations/%s/answers', $conversation->id), ['answers' => ['tribord', 'oui']]);

        self::assertResponseStatusCodeSame(404);
        self::assertCount(0, $this->asyncTransport()->getSent());
    }

    private static function card(): QuestionSet
    {
        return new QuestionSet([
            new Question('Bord du bateau jaune', 'le côté d’où vient le vent', QuestionKind::Single, ['tribord', 'bâbord']),
            new Question('Engagés', null, QuestionKind::Single, ['oui', 'non'], 'non'),
        ]);
    }

    /**
     * A conversation of the user whose last answer is a question card.
     */
    private function cardOf(User $owner): Conversation
    {
        $conversation = new Conversation($owner);
        $conversation->ask('Jaune et bleu se touchent : qui est en faute ?');
        $conversation->answer(self::card()->asText(), self::card());
        $this->conversations()->save($conversation);

        return $conversation;
    }

    private function user(string $name): User
    {
        $user = TestUsers::create($name);
        self::getContainer()->get(UserRepository::class)->save($user);

        return $user;
    }

    /**
     * A conversation of the user, with a question and its answer.
     */
    private function conversationOf(User $owner): Conversation
    {
        $conversation = new Conversation($owner);
        $conversation->ask('What is rule 10?');
        $conversation->answer('Port gives way to starboard.');
        $this->conversations()->save($conversation);

        return $conversation;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postJson(string $uri, array $payload): void
    {
        $this->client->request('POST', $uri, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: json_encode($payload, \JSON_THROW_ON_ERROR));
    }

    private function conversations(): ConversationRepository
    {
        return self::getContainer()->get(ConversationRepository::class);
    }

    private function asyncTransport(): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }
}
