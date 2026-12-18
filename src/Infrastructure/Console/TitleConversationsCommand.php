<?php
declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Application\Chat\Message\GenerateTitle;
use App\Domain\Repository\ConversationRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Gives a title to the conversations that existed before the titles: one GenerateTitle message each, handled by the
 * worker like the titles of the new conversations.
 */
#[AsCommand(name: 'app:conversations:title', description: 'Generate the missing titles of the answered conversations')]
final class TitleConversationsCommand
{
    public function __construct(
        private readonly ConversationRepository $conversations,
        private readonly MessageBusInterface $bus,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $count = 0;
        foreach ($this->conversations->untitled() as $id) {
            $this->bus->dispatch(new GenerateTitle((string) $id));
            ++$count;
        }

        $io->success(0 === $count
            ? 'Every answered conversation has a title.'
            : \sprintf('%d conversation(s) queued: the worker writes their titles.', $count));

        return Command::SUCCESS;
    }
}
