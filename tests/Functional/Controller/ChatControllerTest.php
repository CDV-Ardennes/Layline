<?php
declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Application\Chat\Message\GenerateAnswer;
use App\Domain\Model\Conversation;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class ChatControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Keep one kernel, hence one connection, so the transaction spans every request of the test
        $this->client->disableReboot();
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheHomePageShowsAnEmptyChat(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-controller="chat"]');
        self::assertCount(0, $crawler->filter('.entry'));
        self::assertCount(4, $crawler->filter('.home__role'));
        self::assertCount(1, $crawler->filter('.home form.composer'));
    }

    public function testAskingAFirstQuestionStartsAConversationAndQueuesTheAnswer(): void
    {
        $this->postJson('/conversations', ['question' => 'What is rule 10?']);

        self::assertResponseStatusCodeSame(202);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('What is rule 10?', $data['message']['content']);
        self::assertSame('conversations/'.$data['conversation'], $data['topic']);
        self::assertSame('/conversations/'.$data['conversation'], $data['url']);

        $conversation = $this->conversations()->get(new ConversationId($data['conversation']));
        self::assertTrue($conversation->isAwaitingAnswer());

        $sent = $this->asyncTransport()->getSent();
        self::assertCount(1, $sent);
        self::assertEquals(new GenerateAnswer($data['conversation']), $sent[0]->getMessage());
    }

    public function testAskingAFollowUpQuestion(): void
    {
        $conversation = new Conversation();
        $conversation->ask('What is rule 10?');
        $conversation->answer('Port gives way to starboard.');
        $this->conversations()->save($conversation);

        $this->postJson(\sprintf('/conversations/%s/messages', $conversation->id), ['question' => 'And rule 11?']);

        self::assertResponseStatusCodeSame(202);
        self::assertCount(1, $this->asyncTransport()->getSent());
    }

    public function testABlankQuestionIsRejected(): void
    {
        $this->postJson('/conversations', ['question' => '   ']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(0, $this->asyncTransport()->getSent());
    }

    public function testAnUnknownConversationIsNotFound(): void
    {
        $this->postJson(\sprintf('/conversations/%s/messages', ConversationId::create()), ['question' => 'What is rule 10?']);
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', \sprintf('/conversations/%s', ConversationId::create()));
        self::assertResponseStatusCodeSame(404);
    }

    public function testAConversationPageShowsItsHistory(): void
    {
        $conversation = new Conversation();
        $conversation->ask('What is rule 10?');
        $conversation->answer('Port gives way to starboard.');
        $this->conversations()->save($conversation);

        $crawler = $this->client->request('GET', \sprintf('/conversations/%s', $conversation->id));

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['What is rule 10?', 'Port gives way to starboard.'],
            $crawler->filter('.entry__body')->each(static fn ($node) => $node->text()),
        );
        self::assertSelectorExists(\sprintf('[data-chat-topic-value="conversations/%s"]', $conversation->id));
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
