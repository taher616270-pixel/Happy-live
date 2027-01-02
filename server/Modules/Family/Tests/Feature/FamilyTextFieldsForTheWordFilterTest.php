<?php

declare(strict_types=1);

namespace Modules\Family\Tests\Feature;

use App\Admin\Support\PanelSlots;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * No forbidden word in the families. The families tell the word filter which fields a person types (the `text.fields`
 * slot): the name, the introduction and the notice of a new and of an edited family, each pattern a route the families really have.
 */
final class FamilyTextFieldsForTheWordFilterTest extends TestCase
{
    /** what a person types, by the route that carries it (the edit route has an {id}) */
    private const TYPED = [
        ['api/families/create', 'api/families/create'],
        ['api/families/edit/{id}', 'api/families/edit/5'],
    ];

    public function test_the_text_of_a_family_is_given_to_the_word_filter_on_the_families_own_routes(): void
    {
        $routes = (array) (PanelSlots::get('text.fields', 'families')['routes'] ?? []);
        $this->assertNotSame([], $routes, 'the families register text.fields');

        foreach (self::TYPED as [$uri, $concrete]) {
            $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === $uri && in_array('POST', $r->methods(), true));
            $this->assertNotNull($route, "POST {$uri} is a route of the families");
            $this->assertEqualsCanonicalizing(['name', 'introduce', 'notice'], $this->fieldsFor($routes, $concrete), "POST {$uri} gives its three texts");
        }

        $this->assertSame([], $this->fieldsFor($routes, 'api/families/join'), 'a route that carries no typed text gives nothing');
        $this->assertSame([], $this->fieldsFor($routes, 'api/families/report'));
    }

    /** the word filter's reading of the slot (Modules\WordFilter\Support\TextFields::fieldsFor), for a POST on a uri */
    private function fieldsFor(array $routes, string $uri): array
    {
        $fields = [];
        foreach ($routes as $pattern => $list) {
            if (preg_match('/^(GET|POST|PUT|PATCH|DELETE)\s+(.+)$/', $pattern, $m) === 1) {
                [, $only, $pattern] = $m;
                if ($only !== 'POST') {
                    continue;
                }
            }
            if (Str::is($pattern, $uri)) {
                array_push($fields, ...$list);
            }
        }

        return array_values(array_unique($fields));
    }
}
