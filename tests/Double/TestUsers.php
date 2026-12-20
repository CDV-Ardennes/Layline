<?php
declare(strict_types=1);

namespace App\Tests\Double;

use App\Domain\Model\User;
use App\Domain\ValueObject\Email;

/**
 * Users as Coupée would identify them: a "sub", an email, and the name of their account if it has one.
 */
final class TestUsers
{
    public static function create(string $name = 'john', ?string $fullName = null): User
    {
        $user = new User('sub-'.$name, new Email($name.'@example.com'));
        $user->rename($fullName);

        return $user;
    }
}
