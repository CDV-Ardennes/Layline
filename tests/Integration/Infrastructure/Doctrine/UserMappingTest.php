<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Doctrine;

use App\Domain\Model\User;
use App\Infrastructure\Doctrine\Type\EmailType;
use App\Infrastructure\Doctrine\Type\UserIdType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaValidator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class UserMappingTest extends KernelTestCase
{
    public function testCustomTypesAreRegistered(): void
    {
        self::bootKernel();
        // Custom types live in the connection's TypeProvider, not the global Type registry
        $types = self::getContainer()->get(EntityManagerInterface::class)
            ->getConnection()
            ->getConfiguration()
            ->getTypeProvider();

        self::assertInstanceOf(UserIdType::class, $types->get(UserIdType::NAME));
        self::assertInstanceOf(EmailType::class, $types->get(EmailType::NAME));
    }

    public function testUserIsMappedWithCustomTypes(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $metadata = $em->getClassMetadata(User::class);

        self::assertSame(['id'], $metadata->getIdentifierFieldNames());
        self::assertSame(UserIdType::NAME, $metadata->getTypeOfField('id'));
        self::assertSame(EmailType::NAME, $metadata->getTypeOfField('email'));
        self::assertSame([], new SchemaValidator($em)->validateClass($metadata));
    }
}
