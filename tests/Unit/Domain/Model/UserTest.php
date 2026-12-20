<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Model\User;
use App\Domain\ValueObject\Email;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(User::class)]
final class UserTest extends TestCase
{
    public function testItIsIdentifiedByTheSubjectOfCoupee(): void
    {
        $email = new Email('john@example.com');
        $user = new User('f81d4fae-7dec', $email);

        self::assertSame('f81d4fae-7dec', $user->subject);
        self::assertSame('f81d4fae-7dec', $user->getUserIdentifier());
        self::assertSame($email, $user->email);
        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testItRejectsAnEmptySubject(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new User('', new Email('john@example.com'));
    }

    public function testItsEmailChanges(): void
    {
        $user = new User('f81d4fae-7dec', new Email('john@example.com'));

        $user->changeEmail(new Email('john@club.example'));

        self::assertSame('john@club.example', $user->email->value);
    }

    public function testEachUserGetsADistinctIdentity(): void
    {
        $first = new User('first', new Email('john@example.com'));
        $second = new User('second', new Email('john@example.com'));

        self::assertNotEquals((string) $first->id, (string) $second->id);
    }

    public function testItsNameIsTheOneOfCoupeeTrimmed(): void
    {
        $user = new User('f81d4fae-7dec', new Email('john@example.com'));
        self::assertNull($user->name);

        $user->rename("  John \n Doe ");
        self::assertSame('John Doe', $user->name);

        $user->rename('  ');
        self::assertNull($user->name);

        $user->rename('Jane');
        $user->rename(null);
        self::assertNull($user->name);
    }
}
