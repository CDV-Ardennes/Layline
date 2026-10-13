<?php
declare(strict_types=1);

namespace App\Infrastructure\Media;

use League\Flysystem\FilesystemOperator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Finder\Finder;

/**
 * Uploads the images of data/ to the media storage, keeping their path relative to data/ as key.
 */
#[AsCommand('app:media:import', 'Upload the images of the RCV and of the case book to the media storage (S3)')]
final class ImportMediaCommand
{
    public const array DIRECTORIES = ['rcv-2025-2028', 'livre-des-cas-ws-2025-2028/cas/images', 'divers/images'];
    private const string IMAGES = '/\.(png|jpe?g|gif|webp)$/i';

    public function __construct(
        #[Target('media.storage')]
        private readonly FilesystemOperator $media,
        #[Autowire('%kernel.project_dir%/data')]
        private readonly string $dataDirectory,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('List what would be uploaded, without uploading')] bool $dryRun = false,
        #[Option('Upload even the images already present with the same size')] bool $force = false,
    ): int {
        $directories = array_filter(
            array_map(fn (string $directory): string => $this->dataDirectory.'/'.$directory, self::DIRECTORIES),
            is_dir(...),
        );
        if ([] === $directories) {
            $io->error(\sprintf('No image directory found in %s.', $this->dataDirectory));

            return 1;
        }

        $uploaded = $skipped = $bytes = 0;
        $files = new Finder()->files()->in($directories)->name(self::IMAGES)->sortByName();
        $io->progressStart(\count($files));
        foreach ($files as $file) {
            $key = substr($file->getPathname(), \strlen($this->dataDirectory) + 1);
            $io->progressAdvance();

            if (!$force && $this->media->fileExists($key) && $this->media->fileSize($key) === $file->getSize()) {
                ++$skipped;
                continue;
            }
            if (!$dryRun) {
                $stream = fopen($file->getPathname(), 'r');
                $this->media->writeStream($key, $stream);
                \is_resource($stream) && fclose($stream);
            }
            ++$uploaded;
            $bytes += $file->getSize();
        }
        $io->progressFinish();

        $io->success(\sprintf('%s %d image(s) (%.1f MB), %d already up to date.',
            $dryRun ? 'Would upload' : 'Uploaded', $uploaded, $bytes / 1_048_576, $skipped));

        return 0;
    }
}
