<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\PdoSessionHandler;

/**
 * The sessions are in PostgreSQL, so that a deploy doesn't log the users out, and last 7 days idle
 * (config/packages/framework.yaml).
 */
final class SessionStorageTest extends KernelTestCase
{
    public function testASessionLastsAWeekIdleAndItsCookieOutlivesIt(): void
    {
        self::bootKernel();

        $options = self::getContainer()->getParameter('session.storage.options');

        self::assertSame(604_800, $options['gc_maxlifetime']);
        self::assertSame(2_592_000, $options['cookie_lifetime']);
    }

    public function testASessionIsStoredInTheDatabase(): void
    {
        self::bootKernel();
        $handler = self::getContainer()->get('session.handler');
        self::assertInstanceOf(PdoSessionHandler::class, $handler);
        $connection = self::getContainer()->get(Connection::class);
        $id = bin2hex(random_bytes(16));

        try {
            $handler->open('', 'PHPSESSID');
            $handler->read($id);
            $handler->write($id, 'logged in');
            $handler->close();

            self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM sessions WHERE sess_id = ?', [$id]));
            $handler->open('', 'PHPSESSID');
            self::assertSame('logged in', $handler->read($id));
            $handler->close();
        } finally {
            $handler->open('', 'PHPSESSID');
            $handler->destroy($id);
            $handler->close();
        }
    }
}
