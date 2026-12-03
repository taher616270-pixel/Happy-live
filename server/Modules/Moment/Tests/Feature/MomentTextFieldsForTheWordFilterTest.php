<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use App\Admin\Support\PanelSlots;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\Moment\Providers\MomentServiceProvider;
use Tests\TestCase;

/**
 * Owner 11-21: no forbidden word in the moments. The moments tell the word filter which fields a person types (the `text.fields`
 * slot): the text of a new moment (`contacts`) and of a comment, and each pattern is a route the moments really have.
 */
final class MomentTextFieldsForTheWordFilterTest extends TestCase
{
    /** what a person types, by the route and method that carry it */
    private const TYPED = [
        ['POST', 'api/moment', 'contacts'],
        ['POST', 'api/moment/{moment_id}/comment', 'comment'],
    ];

    public function test_the_text_of_a_moment_and_of_a_comment_are_given_to_the_word_filter_on_the_moments_own_routes(): void
    {
        PanelSlots::forget('text.fields', 'moments');
        MomentServiceProvider::registerFeatureRegistrations();
        $routes = (array) (PanelSlots::get('text.fields', 'moments')['routes'] ?? []);
        $this->assertNotSame([], $routes, 'the moments register text.fields');

        foreach (self::TYPED as [$method, $uri, $field]) {
            $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === $uri && in_array($method, $r->methods(), true));
            $this->assertNotNull($route, "{$method} {$uri} is a route of the moments");
            $this->assertContains($field, $this->fieldsFor($routes, $method, $uri), "{$method} {$uri} gives {$field}");
        }

        $this->assertSame([], $this->fieldsFor($routes, 'POST', 'api/moment/{moment_id}/gift'), 'a route that carries no typed text gives nothing');
        $this->assertSame([], $this->fieldsFor($routes, 'POST', 'api/moment/{moment_id}/report'));
    }

    /** the word filter's reading of the slot (Modules\WordFilter\Support\TextFields::fieldsFor), on a uri and a method */
    private function fieldsFor(array $routes, string $method, string $uri): array
    {
        $fields = [];
        foreach ($routes as $pattern => $list) {
            $only = null;
            if (preg_match('/^(GET|POST|PUT|PATCH|DELETE)\s+(.+)$/', $pattern, $m) === 1) {
                [, $only, $pattern] = $m;
            }
            $methodOk = $only !== null ? $only === $method : in_array($method, ['POST', 'PUT', 'PATCH'], true);
            if ($methodOk && Str::is($pattern, $uri)) {
                array_push($fields, ...$list);
            }
        }

        return array_values(array_unique($fields));
    }
}
