<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject\Id;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Id\ConversationId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

#[CoversClass(ConversationId::class)]
final class ConversationIdTest extends TestCase
{
    public function testItIsBuiltFromAValidUuid(): void
    {
        self::assertSame(
            '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d',
            (string) new ConversationId('0199C7A2-3F4E-7A1B-9C2D-4E5F6A7B8C9D'),
        );
    }

    #[TestWith([''])]
    #[TestWith(['not-a-uuid'])]
    public function testItRejectsAnInvalidUuid(string $value): void
    {
        try {
            new ConversationId($value);
            self::fail('ValueObjectException was not thrown');
        } catch (ValueObjectException $e) {
            self::assertSame($value, $e->received);
            self::assertSame('Invalid UUID format for ConversationId', $e->reason);
        }
    }

    public function testCreateGeneratesUniqueUuidV7(): void
    {
        $id = ConversationId::create();

        self::assertInstanceOf(UuidV7::class, $id->value);
        self::assertNotEquals((string) $id, (string) ConversationId::create());
    }
}
