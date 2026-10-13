<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Media;

use App\Infrastructure\Media\ImportMediaCommand;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ImportMediaCommand::class)]
final class ImportMediaCommandTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../../../Fixtures/media';

    private Filesystem $media;
    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->media = new Filesystem(new InMemoryFilesystemAdapter());
        $application = new Application();
        $application->addCommand(new ImportMediaCommand($this->media, self::FIXTURES));
        $this->tester = new CommandTester($application->find('app:media:import'));
    }

    public function testItUploadsTheImagesUnderTheirPathInData(): void
    {
        $this->tester->execute([]);

        $this->tester->assertCommandIsSuccessful();
        self::assertSame('GIF89a-fixture', $this->media->read('rcv-2025-2028/signaux-de-course/flag.gif'));
        self::assertTrue($this->media->fileExists('livre-des-cas-ws-2025-2028/cas/images/cas-002-1.png'));
        self::assertTrue($this->media->fileExists('divers/images/manuel-du-juge/i10-depart.png'));
        self::assertFalse($this->media->fileExists('rcv-2025-2028/notes.md'), 'only images');
        self::assertStringContainsString('Uploaded 3 image(s)', $this->tester->getDisplay());
    }

    public function testImagesAlreadyUpToDateAreSkipped(): void
    {
        $this->tester->execute([]);
        $this->tester->execute([]);

        self::assertStringContainsString('Uploaded 0 image(s) (0.0 MB), 3 already up to date', $this->tester->getDisplay());
    }

    public function testForceUploadsAgain(): void
    {
        $this->tester->execute([]);
        $this->tester->execute(['--force' => true]);

        self::assertStringContainsString('Uploaded 3 image(s)', $this->tester->getDisplay());
    }

    public function testDryRunUploadsNothing(): void
    {
        $this->tester->execute(['--dry-run' => true]);

        self::assertStringContainsString('Would upload 3 image(s)', $this->tester->getDisplay());
        self::assertFalse($this->media->fileExists('rcv-2025-2028/signaux-de-course/flag.gif'));
    }
}
