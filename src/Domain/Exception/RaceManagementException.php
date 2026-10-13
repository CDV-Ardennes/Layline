<?php
declare(strict_types=1);

namespace App\Domain\Exception;

/**
 * A race management computation that cannot be made (no reach speed, current as strong as the wind…).
 */
final class RaceManagementException extends \DomainException implements Exception
{
}
