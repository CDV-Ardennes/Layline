<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Media;

use App\Infrastructure\Media\MediaUrls;
use App\Tests\Double\TestMediaUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(MediaUrls::class)]
final class MediaUrlsTest extends TestCase
{
    public function testRelativeImagesPointToTheMediaRoute(): void
    {
        $markdown = "Voir le pavillon :\n\n![AP](signaux-de-course/0c36.jpeg)\n\n> - Légende ![animation](animations/f02b.gif)";

        self::assertSame(
            "Voir le pavillon :\n\n![AP](/media/rcv-2025-2028/signaux-de-course/0c36.jpeg)\n\n> - Légende ![animation](/media/rcv-2025-2028/animations/f02b.gif)",
            TestMediaUrls::create()->resolve($markdown, 'rcv-2025-2028'),
        );
    }

    public function testPathsAreNormalized(): void
    {
        self::assertSame(
            '![](/media/livre-des-cas-ws-2025-2028/cas/images/cas-002-1.png)',
            TestMediaUrls::create()->resolve('![](./images/../images/cas-002-1.png)', 'livre-des-cas-ws-2025-2028/cas/'),
        );
    }

    #[TestWith(['![](https://example.com/x.png)'])]
    #[TestWith(['![](/media/rcv-2025-2028/x.png)'])]
    #[TestWith(['![](data:image/png;base64,AAAA)'])]
    #[TestWith(['[un lien](annexe-b.md) et du texte'])]
    public function testAbsoluteImagesAndLinksAreLeftAlone(string $markdown): void
    {
        self::assertSame($markdown, TestMediaUrls::create()->resolve($markdown, 'rcv-2025-2028'));
    }
}
