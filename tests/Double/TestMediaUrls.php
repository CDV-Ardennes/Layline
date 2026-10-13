<?php
declare(strict_types=1);

namespace App\Tests\Double;

use App\Infrastructure\Media\MediaUrls;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * MediaUrls with the real media route, without booting the kernel.
 */
final class TestMediaUrls
{
    public static function create(): MediaUrls
    {
        $routes = new RouteCollection();
        $routes->add('media', new Route('/media/{path}', requirements: ['path' => '.+\.(?:png|jpe?g|gif|webp)']));

        return new MediaUrls(new UrlGenerator($routes, new RequestContext()));
    }
}
