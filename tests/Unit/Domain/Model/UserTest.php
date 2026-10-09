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
    public function testItIsCreatedWithTheGivenEmail(): void
    {
        $email = new Email('john@example.com');

        self::assertSame($email, new User($email)->email);
    }

    public function testItGetsAnIdentityOnCreation(): void
    {
        $user = new User(new Email('john@example.com'));

        self::assertNotSame('', (string) $user->id);
    }

    public function testEachUserGetsADistinctIdentity(): void
    {
        $first = new User(new Email('john@example.com'));
        $second = new User(new Email('john@example.com'));

        self::assertNotEquals((string) $first->id, (string) $second->id);
    }
}
