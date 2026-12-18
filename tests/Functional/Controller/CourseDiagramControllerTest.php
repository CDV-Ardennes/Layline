<?php
declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Domain\Model\Conversation;
use App\Domain\Model\User;
use App\Domain\RaceCourse\CoursePresets;
use App\Domain\RaceCourse\Shape;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Repository\UserRepository;
use App\Tests\Double\TestUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The diagrams of the courses drawn in a conversation, shown in its answers.
 */
final class CourseDiagramControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private User $john;
    private Conversation $conversation;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->beginTransaction();
        $this->john = $this->user('john');
        $this->conversation = new Conversation($this->john);
        $this->conversation->ask('Trace le parcours L2.');
        $this->conversation->defineCourse(CoursePresets::build(Shape::L, 2));
        self::getContainer()->get(ConversationRepository::class)->save($this->conversation);
    }

    protected function tearDown(): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheOwnerSeesTheDiagram(): void
    {
        $this->client->loginUser($this->john);

        $this->client->request('GET', $this->url('l2'));

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/svg+xml; charset=UTF-8');
        self::assertResponseHeaderSame('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'");
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        $cache = (string) $this->client->getResponse()->headers->get('Cache-Control');
        self::assertStringContainsString('private', $cache);
        self::assertStringContainsString('no-cache', $cache);
        $svg = (string) $this->client->getResponse()->getContent();
        self::assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg"', $svg);
        self::assertStringContainsString('<title id="parcours-l2-title">Parcours L2</title>', $svg);

        // the same diagram again: not sent twice
        $this->client->request('GET', $this->url('l2'), server: ['HTTP_IF_NONE_MATCH' => (string) $this->client->getResponse()->headers->get('ETag')]);
        self::assertResponseStatusCodeSame(304);
    }

    public function testTheDiagramOfSomeoneElseIsNotFound(): void
    {
        $this->client->loginUser($this->user('jane'));

        $this->client->request('GET', $this->url('l2'));

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnAnonymousVisitorGetsNothing(): void
    {
        // under /media/, the images are public: the conversation is not
        $this->client->request('GET', $this->url('l2'));

        self::assertResponseStatusCodeSame(404);
    }

    public function testACourseNotDrawnIsNotFound(): void
    {
        $this->client->loginUser($this->john);

        $this->client->request('GET', $this->url('w3'));

        self::assertResponseStatusCodeSame(404);
    }

    private function url(string $slug): string
    {
        return \sprintf('/media/conversations/%s/parcours/%s.svg', $this->conversation->id, $slug);
    }

    private function user(string $name): User
    {
        $user = TestUsers::create($name);
        self::getContainer()->get(UserRepository::class)->save($user);

        return $user;
    }
}
