<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Console;

use App\Application\Chat\Message\GenerateTitle;
use App\Domain\Model\Conversation;
use App\Infrastructure\Console\TitleConversationsCommand;
use App\Tests\Double\InMemoryConversationRepository;
use App\Tests\Double\SpyMessageBus;
use App\Tests\Double\TestUsers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(TitleConversationsCommand::class)]
final class TitleConversationsCommandTest extends TestCase
{
    public function testItQueuesATitleForEachAnsweredConversationWithoutOne(): void
    {
        $conversations = new InMemoryConversationRepository();
        $untitled = new Conversation(TestUsers::create());
        $untitled->ask('Rule 10?');
        $untitled->answer('Port gives way.');
        $titled = new Conversation(TestUsers::create());
        $titled->ask('Rule 11?');
        $titled->answer('Windward keeps clear.');
        $titled->entitle('Au vent');
        $unanswered = new Conversation(TestUsers::create());
        $unanswered->ask('Rule 12?');
        foreach ([$untitled, $titled, $unanswered] as $conversation) {
            $conversations->save($conversation);
        }
        $bus = new SpyMessageBus();
        $tester = $this->tester($conversations, $bus);

        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertEquals([new GenerateTitle((string) $untitled->id)], $bus->dispatched);
        self::assertStringContainsString('1 conversation(s) queued', $tester->getDisplay());
    }

    public function testNothingToTitle(): void
    {
        $bus = new SpyMessageBus();
        $tester = $this->tester(new InMemoryConversationRepository(), $bus);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame([], $bus->dispatched);
        self::assertStringContainsString('Every answered conversation has a title.', $tester->getDisplay());
    }

    private function tester(InMemoryConversationRepository $conversations, SpyMessageBus $bus): CommandTester
    {
        $application = new Application();
        $application->addCommand(new TitleConversationsCommand($conversations, $bus));

        return new CommandTester($application->find('app:conversations:title'));
    }
}
