<?php

namespace Modules\Levels\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * `php artisan route:cache` refuses two routes with one name ("Another route has already been assigned name ..."): a client that caches its routes
 * cannot start. The bulk image page was declared with one name for its GET and its POST.
 */
class LevelsRouteNamesAreUniqueTest extends TestCase
{
    public function test_no_two_routes_of_the_levels_controllers_share_a_name(): void
    {
        $names = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();   // a name that ends with a dot is a group prefix with no name of its own: route:cache lets it repeat
            if ($name === null || str_ends_with($name, '.') || ! str_starts_with(ltrim((string) ($route->getAction('controller') ?? ''), chr(92)), 'Modules\\Levels\\')) {
                continue;
            }
            $names[$name][] = implode('|', $route->methods()) . ' ' . $route->uri();
        }

        $dups = array_filter($names, fn (array $uses) => count($uses) > 1);
        $this->assertSame([], $dups, 'route names used twice (route:cache fails)');
    }
}
