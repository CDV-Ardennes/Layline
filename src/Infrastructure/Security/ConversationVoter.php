<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Model\Conversation;
use App\Domain\Model\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * A conversation is private: only the person who started it may read it and ask in it.
 *
 * @extends Voter<string, Conversation>
 */
final class ConversationVoter extends Voter
{
    public const string ACCESS = 'CONVERSATION_ACCESS';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::ACCESS === $attribute && $subject instanceof Conversation;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $subject->isOwnedBy($user);
    }
}
