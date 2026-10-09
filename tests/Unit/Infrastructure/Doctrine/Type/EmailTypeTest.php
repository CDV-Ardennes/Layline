<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Email;
use App\Infrastructure\Doctrine\Type\EmailType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EmailType::class)]
final class EmailTypeTest extends TestCase
{
    private EmailType $type;
    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        $this->type = new EmailType();
        $this->platform = new PostgreSQLPlatform();
    }

    public function testItUsesAVarcharColumn(): void
    {
        self::assertSame('VARCHAR(180)', $this->type->getSQLDeclaration(['length' => 180], $this->platform));
    }

    public function testItConvertsAnEmailToItsDatabaseValue(): void
    {
        self::assertSame('john@example.com', $this->type->convertToDatabaseValue(new Email('john@example.com'), $this->platform));
    }

    public function testItConvertsNullToTheDatabase(): void
    {
        self::assertNull($this->type->convertToDatabaseValue(null, $this->platform));
    }

    public function testItRejectsAnUnsupportedPhpValue(): void
    {
        $this->expectException(InvalidType::class);

        $this->type->convertToDatabaseValue('john@example.com', $this->platform);
    }

    public function testItConvertsADatabaseValueToAnEmail(): void
    {
        $email = $this->type->convertToPHPValue('john@example.com', $this->platform);

        self::assertInstanceOf(Email::class, $email);
        self::assertSame('john@example.com', $email->value);
    }

    public function testItConvertsNullFromTheDatabase(): void
    {
        self::assertNull($this->type->convertToPHPValue(null, $this->platform));
    }

    public function testItLeavesAnEmailUntouched(): void
    {
        $email = new Email('john@example.com');

        self::assertSame($email, $this->type->convertToPHPValue($email, $this->platform));
    }

    public function testItRejectsAnInvalidDatabaseValue(): void
    {
        $this->expectException(ValueNotConvertible::class);

        $this->type->convertToPHPValue('not-an-email', $this->platform);
    }
}
