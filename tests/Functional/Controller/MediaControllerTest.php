<?php
declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use League\Flysystem\FilesystemOperator;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MediaControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot(); // keep the in-memory media storage between setup and request
        /** @var FilesystemOperator $media */
        $media = self::getContainer()->get('media.storage');
        $media->write('rcv-2025-2028/signaux-de-course/flag.gif', 'GIF89a-fixture');
    }

    public function testItServesAnImageWithLongLivedCache(): void
    {
        $this->client->request('GET', '/media/rcv-2025-2028/signaux-de-course/flag.gif');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/gif');
        self::assertStringContainsString('immutable', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertStringContainsString('max-age=31536000', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame('GIF89a-fixture', $this->client->getInternalResponse()->getContent());
    }

    public function testAMissingImageIsNotFound(): void
    {
        $this->client->request('GET', '/media/rcv-2025-2028/signaux-de-course/missing.gif');

        self::assertResponseStatusCodeSame(404);
    }

    public function testOnlyImagesAreServed(): void
    {
        $this->client->request('GET', '/media/rcv-2025-2028/md/0.1-introduction.md');

        self::assertResponseStatusCodeSame(404);
    }

    public function testParentDirectoriesCannotBeReached(): void
    {
        $this->client->request('GET', '/media/../../.env.png');

        self::assertResponseStatusCodeSame(404);
    }
}
