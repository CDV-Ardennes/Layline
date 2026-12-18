<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Domain\Exception\ConversationException;
use App\Domain\Exception\ValueObjectException;
use App\Domain\Model\Conversation;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use App\Infrastructure\Security\ConversationVoter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The conversations of the routes, for their owner only. Someone else's conversation is not found either: nobody
 * learns that it exists.
 */
final class OwnedConversations
{
    public function __construct(
        private readonly ConversationRepository $conversations,
        private readonly AuthorizationCheckerInterface $authorization,
    ) {
    }

    /**
     * @throws NotFoundHttpException
     */
    public function get(string $id): Conversation
    {
        try {
            $conversation = $this->conversations->get(new ConversationId($id));
        } catch (ValueObjectException|ConversationException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
        if (!$this->authorization->isGranted(ConversationVoter::ACCESS, $conversation)) {
            throw new NotFoundHttpException(\sprintf('Conversation "%s" not found.', $id));
        }

        return $conversation;
    }
}
