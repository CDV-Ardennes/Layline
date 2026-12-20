<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Exception\ValueObjectException;
use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\AttributesBasedUserProviderInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Loads the users by the "sub" claim of Coupée. At a login, the OIDC authenticator passes the claims of the person as
 * attributes: any Coupée account may use Layline, so the first login creates the user, and each login refreshes the
 * email and the name. CoupeePassportListener has already refused an unverified email. A session only reloads an existing user.
 *
 * @implements AttributesBasedUserProviderInterface<User>
 */
final readonly class UserProvider implements AttributesBasedUserProviderInterface
{
    public function __construct(private UserRepository $users)
    {
    }

    /**
     * @param array<mixed> $attributes the claims of Coupée at a login, none when a session reloads the user
     */
    public function loadUserByIdentifier(string $identifier, array $attributes = []): User
    {
        $user = $this->users->findBySubject($identifier);
        if ([] === $attributes) {
            return $user ?? throw self::notFound($identifier);
        }

        try {
            $email = new Email(\is_string($attributes['email'] ?? null) ? $attributes['email'] : '');
        } catch (ValueObjectException) {
            throw new AuthenticationException('Coupée gave no valid email.');
        }

        if (null === $user) {
            $user = new User($identifier, $email);
        } else {
            $user->changeEmail($email);
        }
        // shown on the feuilles they share, instead of the email; an account without a name has none anymore
        $user->rename(\is_string($attributes['name'] ?? null) ? $attributes['name'] : null);
        $this->users->save($user);

        return $user;
    }

    public function refreshUser(UserInterface $user): User
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(\sprintf('Instances of "%s" are not supported.', $user::class));
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return User::class === $class || is_subclass_of($class, User::class);
    }

    private static function notFound(string $identifier): UserNotFoundException
    {
        $exception = new UserNotFoundException();
        $exception->setUserIdentifier($identifier);

        return $exception;
    }
}
