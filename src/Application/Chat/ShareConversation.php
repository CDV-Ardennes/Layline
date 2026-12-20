<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Domain\Exception\ConversationException;
use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationShare;
use App\Domain\Repository\ConversationShareRepository;

/**
 * « Partager » and « Mettre à jour le partage »: the conversation's one link, created the first time, then brought up
 * to its last answer for 30 more days.
 */
final class ShareConversation
{
    public function __construct(private readonly ConversationShareRepository $shares)
    {
    }

    /**
     * @param bool $update false to keep an existing share as it is
     *
     * @return array{ConversationShare, bool} the share, and whether it was just created
     *
     * @throws ConversationException when the conversation has no answer yet
     */
    public function __invoke(Conversation $conversation, bool $update = true): array
    {
        $share = $this->shares->findByConversation($conversation);
        if (null === $share) {
            $share = new ConversationShare($conversation);
            $this->shares->save($share);

            return [$share, true];
        }
        if ($update) {
            $share->refresh();
            $this->shares->save($share);
        }

        return [$share, false];
    }
}
