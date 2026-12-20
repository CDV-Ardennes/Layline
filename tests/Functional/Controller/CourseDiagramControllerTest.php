<?php
declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationShare;
use App\Domain\Model\User;
use App\Domain\RaceCourse\CoursePresets;
use App\Domain\RaceCourse\Shape;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Repository\ConversationShareRepository;
use App\Domain\Repository\UserRepository;
use App\Tests\Double\TestUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The diagrams of the courses drawn in a conversation, shown in its answers.
 */
final class CourseDiagramControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;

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

    public function testTheLinkOfAShareOpensTheDiagramsOfItsFeuille(): void
    {
        $share = $this->share($this->conversation);

        // read without a login, from the shared page
        $this->client->request('GET', $this->url('l2').'?share='.$share->token);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/svg+xml; charset=UTF-8');
        self::assertStringContainsString('<title id="parcours-l2-title">Parcours L2</title>', (string) $this->client->getResponse()->getContent());
    }

    public function testTheLinkOfAShareOpensNoOtherFeuille(): void
    {
        $janes = new Conversation($this->user('jane'));
        $janes->ask('Trace le parcours W3.');
        $janes->answer('Voici le parcours.');
        $this->conversations()->save($janes);
        $share = $this->share($janes);

        $this->client->request('GET', $this->url('l2').'?share='.$share->token);

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnExpiredOrUnknownShareOpensNothing(): void
    {
        $clock = self::mockTime('2026-12-18 09:00:00');
        $share = $this->share($this->conversation);
        $clock->sleep(30 * 86400);

        $this->client->request('GET', $this->url('l2').'?share='.$share->token);
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', $this->url('l2').'?share=forged');
        self::assertResponseStatusCodeSame(404);
    }

    private function share(Conversation $conversation): ConversationShare
    {
        if (null === $conversation->lastAnswerAt()) {
            $conversation->answer('Voici le parcours.');
            $this->conversations()->save($conversation);
        }
        $share = new ConversationShare($conversation);
        self::getContainer()->get(ConversationShareRepository::class)->save($share);

        return $share;
    }

    private function conversations(): ConversationRepository
    {
        return self::getContainer()->get(ConversationRepository::class);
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
