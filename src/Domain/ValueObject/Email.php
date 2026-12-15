<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;

final readonly class Email
{
    public function __construct(public private(set) string $value)
    {
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new ValueObjectException($value, 'Invalid email address');
        }
    }
}
