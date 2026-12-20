<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Mercure;

use App\Domain\Model\Conversation;
use App\Domain\Model\Question;
use App\Domain\Model\QuestionKind;
use App\Domain\Model\QuestionSet;
use App\Infrastructure\Mercure\MercureAnswerStream;
use App\Tests\Double\TestUsers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;
use Symfony\Component\Mercure\MockHub;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(MercureAnswerStream::class)]
final class MercureAnswerStreamTest extends TestCase
{
    public function testTheAnswerComesWithThePdfOfTheDocumentsDraftedForIt(): void
    {
        $updates = [];
        $hub = new MockHub('https://hub.test/.well-known/mercure', new StaticTokenProvider('token'), static function (Update $update) use (&$updates): string {
            $updates[] = $update;

            return 'id';
        });
        $routes = new RouteCollection();
        $routes->add('race_document_pdf', new Route('/conversations/{id}/documents/{template}.pdf'));
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Rédige les IC.');
        $conversation->draftDocument('ic-type-vl', 'Instructions de course', null, "# IC\n");
        $answer = $conversation->answer('Voici les IC.');

        (new MercureAnswerStream($hub, new UrlGenerator($routes, new RequestContext())))->done($conversation->id, $answer);

        self::assertCount(1, $updates);
        self::assertSame('done', $updates[0]->getType());
        self::assertTrue($updates[0]->isPrivate());
        self::assertSame([
            'id' => $answer->id->toRfc4122(),
            'content' => 'Voici les IC.',
            'documents' => [\sprintf('/conversations/%s/documents/ic-type-vl.pdf', $conversation->id)],
            'questions' => null,
        ], json_decode($updates[0]->getData(), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testAQuestionCardComesWithTheAnswerThatAsksIt(): void
    {
        $updates = [];
        $hub = new MockHub('https://hub.test/.well-known/mercure', new StaticTokenProvider('token'), static function (Update $update) use (&$updates): string {
            $updates[] = $update;

            return 'id';
        });
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Tribord et bâbord se croisent, qui est en faute ?');
        $answer = $conversation->answer('Questions : …', new QuestionSet([
            new Question('Allure', 'au moment du contact', QuestionKind::Single, ['au près', 'au portant']),
        ]));

        (new MercureAnswerStream($hub, new UrlGenerator(new RouteCollection(), new RequestContext())))->done($conversation->id, $answer);

        self::assertSame(
            ['questions' => [['label' => 'Allure', 'hint' => 'au moment du contact', 'kind' => 'choix', 'choices' => ['au près', 'au portant'], 'default' => null]], 'canGenerate' => false],
            json_decode($updates[0]->getData(), true, flags: \JSON_THROW_ON_ERROR)['questions'],
        );
    }

    public function testTheTitleIsPushedToTheOpenPage(): void
    {
        $updates = [];
        $hub = new MockHub('https://hub.test/.well-known/mercure', new StaticTokenProvider('token'), static function (Update $update) use (&$updates): string {
            $updates[] = $update;

            return 'id';
        });
        $conversation = new Conversation(TestUsers::create());

        (new MercureAnswerStream($hub, new UrlGenerator(new RouteCollection(), new RequestContext())))->title($conversation->id, 'Place à la marque');

        self::assertCount(1, $updates);
        self::assertSame('title', $updates[0]->getType());
        self::assertTrue($updates[0]->isPrivate());
        self::assertSame([\sprintf('conversations/%s', $conversation->id)], $updates[0]->getTopics());
        self::assertSame(['title' => 'Place à la marque'], json_decode($updates[0]->getData(), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testTheSummaryIsPushedWithTheUrlOfItsPdf(): void
    {
        $updates = [];
        $hub = new MockHub('https://hub.test/.well-known/mercure', new StaticTokenProvider('token'), static function (Update $update) use (&$updates): string {
            $updates[] = $update;

            return 'id';
        });
        $routes = new RouteCollection();
        $routes->add('digest_pdf', new Route('/conversations/{id}/digest.pdf'));
        $conversation = new Conversation(TestUsers::create());
        $stream = new MercureAnswerStream($hub, new UrlGenerator($routes, new RequestContext()));

        $stream->digest($conversation->id);
        $stream->digestFailed($conversation->id);

        self::assertCount(2, $updates);
        self::assertSame('digest', $updates[0]->getType());
        self::assertTrue($updates[0]->isPrivate());
        self::assertSame([\sprintf('conversations/%s', $conversation->id)], $updates[0]->getTopics());
        self::assertSame(['url' => \sprintf('/conversations/%s/digest.pdf', $conversation->id)], json_decode($updates[0]->getData(), true, flags: \JSON_THROW_ON_ERROR));
        // not "error", which the page takes for a failed answer
        self::assertSame('digest-failed', $updates[1]->getType());
        self::assertTrue($updates[1]->isPrivate());
    }
}
