<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

/**
 * Refuses a login with Coupée when Coupée hasn't verified the email of the account. It runs before the UserCheckerListener
 * of Symfony (priority 256), which loads the user first: no user is created for an unverified email.
 */
#[AsEventListener(priority: 512)]
final readonly class CoupeePassportListener
{
    public const string EMAIL_NOT_VERIFIED = 'login_failed.email_not_verified';

    public function __invoke(CheckPassportEvent $event): void
    {
        $passport = $event->getPassport();
        $badge = $passport->getBadge(UserBadge::class);
        if (!\is_array($passport->getAttribute('oidc_token_data')) || !$badge instanceof UserBadge) {
            return;
        }

        if (true !== ($badge->getAttributes()['email_verified'] ?? null)) {
            throw new CustomUserMessageAuthenticationException(self::EMAIL_NOT_VERIFIED);
        }
    }
}
