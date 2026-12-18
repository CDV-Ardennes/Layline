<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Mercure;

use App\Domain\Model\Conversation;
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
        ], json_decode($updates[0]->getData(), true, flags: \JSON_THROW_ON_ERROR));
    }
}
