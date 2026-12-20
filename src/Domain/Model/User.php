<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\UserId;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A person who logged in with Coupée, the SSO of the CDV Ardennes. Coupée authenticates: the "sub" claim of its
 * tokens identifies the person, and the email and the name are refreshed at each login.
 */
#[Entity]
#[Table(name: 'app_user')]
class User implements UserInterface
{
    #[Id]
    #[Column(type: 'user_id')]
    public private(set) UserId $id;

    /** the "sub" claim of Coupée: stable, unlike the email */
    #[Column(length: 255, unique: true)]
    public private(set) string $subject;

    #[Column(type: 'email', length: 180)]
    public private(set) Email $email;

    /** the "name" claim of Coupée, shown on the feuilles they share instead of the email; null when Coupée has none */
    #[Column(length: 255, nullable: true)]
    public private(set) ?string $name = null;

    public function __construct(string $subject, Email $email)
    {
        if ('' === $subject) {
            throw new \InvalidArgumentException('The subject of a user cannot be empty.');
        }
        $this->id = UserId::create();
        $this->subject = $subject;
        $this->email = $email;
    }

    public function changeEmail(Email $email): void
    {
        $this->email = $email;
    }

    public function rename(?string $name): void
    {
        $name = null === $name ? '' : trim((string) preg_replace('/\s+/u', ' ', $name));
        $this->name = '' === $name ? null : mb_substr($name, 0, 255);
    }

    public function getUserIdentifier(): string
    {
        \assert('' !== $this->subject, 'The constructor refuses an empty subject.');

        return $this->subject;
    }

    /**
     * Layline has no roles: every logged-in person may ask questions.
     */
    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }
}
