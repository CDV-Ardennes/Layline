<?php
declare(strict_types=1);

namespace App\Tests\Double;

use App\Infrastructure\RaceCourse\CourseDiagramUrls;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * CourseDiagramUrls with the real route of the course diagrams, without booting the kernel.
 */
final class TestCourseDiagramUrls
{
    public static function create(): CourseDiagramUrls
    {
        $routes = new RouteCollection();
        $routes->add(CourseDiagramUrls::ROUTE, new Route('/media/conversations/{id}/parcours/{slug}.svg', requirements: ['id' => Requirement::UUID, 'slug' => CourseDiagramUrls::SLUG]));

        return new CourseDiagramUrls(new UrlGenerator($routes, new RequestContext()));
    }
}
