<?php
declare(strict_types=1);

namespace App\Tests\Double;

use App\Domain\Model\User;
use App\Domain\ValueObject\Email;

/**
 * Users as Coupée would identify them: a "sub" and an email.
 */
final class TestUsers
{
    public static function create(string $name = 'john'): User
    {
        return new User('sub-'.$name, new Email($name.'@example.com'));
    }
}
