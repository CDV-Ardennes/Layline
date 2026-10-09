<?php
declare(strict_types=1);

namespace App\Domain\Exception;

final class ValueObjectException extends \InvalidArgumentException implements Exception
{
    public function __construct(private(set) string $received, private(set) string $reason)
    {
        parent::__construct(sprintf('Invalid value "%s": %s', $received, $reason));
    }
}
