<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\ConversationId;
use App\Infrastructure\Doctrine\Type\ConversationIdType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConversationIdType::class)]
final class ConversationIdTypeTest extends TestCase
{
    private const string UUID = '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d';

    private ConversationIdType $type;
    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        $this->type = new ConversationIdType();
        $this->platform = new PostgreSQLPlatform();
    }

    public function testItUsesANativeUuidColumnOnPostgres(): void
    {
        self::assertSame('UUID', $this->type->getSQLDeclaration([], $this->platform));
    }

    public function testItConvertsToTheDatabase(): void
    {
        self::assertSame(self::UUID, $this->type->convertToDatabaseValue(new ConversationId(self::UUID), $this->platform));
        self::assertNull($this->type->convertToDatabaseValue(null, $this->platform));
    }

    public function testItRejectsAnUnsupportedPhpValue(): void
    {
        $this->expectException(InvalidType::class);

        $this->type->convertToDatabaseValue(self::UUID, $this->platform);
    }

    public function testItConvertsFromTheDatabase(): void
    {
        self::assertEquals(new ConversationId(self::UUID), $this->type->convertToPHPValue(self::UUID, $this->platform));
        self::assertNull($this->type->convertToPHPValue(null, $this->platform));
    }

    public function testItRejectsAnInvalidDatabaseValue(): void
    {
        $this->expectException(ValueNotConvertible::class);

        $this->type->convertToPHPValue('not-a-uuid', $this->platform);
    }
}
