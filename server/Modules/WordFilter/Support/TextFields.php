<?php

declare(strict_types=1);

namespace Modules\WordFilter\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Which request fields carry text a person typed. A feature declares its own in the panel slot `text.fields` (data: routes =>
 * [pattern => fields]) from its provider, whether or not this feature is installed; register() adds the fields of the base's own
 * screens. The word filter reads both and refuses a request whose declared field holds a listed word; a feature that is off
 * registers nothing, so nothing of it is checked.
 *
 * An entry is a route pattern => the fields. The pattern is matched against the route's uri (`*` wildcard, `Str::is`), optionally
 * prefixed by one method (`POST api/chat/*`); without a method every write method (POST, PUT, PATCH) is checked. A field is a
 * dotted path of the request input, `*` for every item of a list (`messages.*.text`).
 */
final class TextFields
{
    /** @var array<string, array<string, list<string>>> owner => [pattern => fields] */
    private static array $entries = [];

    /** @param array<string, list<string>> $routes pattern => fields */
    public static function register(string $owner, array $routes): void
    {
        foreach ($routes as $pattern => $fields) {
            if (! is_string($pattern) || trim($pattern) === '' || $fields === [] || array_filter($fields, fn ($f) => ! is_string($f) || trim($f) === '') !== []) {
                throw new \InvalidArgumentException("text_fields of '{$owner}': '{$pattern}' needs a route pattern and a list of field names");
            }
        }
        self::$entries[$owner] = $routes;
    }

    /** @return list<string> the fields declared for this request, deduplicated */
    public static function fieldsFor(Request $request): array
    {
        $route = $request->route();
        $entries = self::$entries;
        foreach (\App\Admin\Support\PanelSlots::all('text.fields') as $slot) {
            $entries[] = (array) ($slot['routes'] ?? []);
        }
        if ($route === null || $entries === []) {
            return [];
        }
        $uri = $route->uri();
        $method = $request->method();
        $fields = [];
        foreach ($entries as $routes) {
            foreach ($routes as $pattern => $list) {
                $m = null;
                if (preg_match('/^(GET|POST|PUT|PATCH|DELETE)\s+(.+)$/', $pattern, $parts) === 1) {
                    [, $m, $pattern] = $parts;
                }
                $methodOk = $m !== null ? $m === $method : in_array($method, ['POST', 'PUT', 'PATCH'], true);
                if ($methodOk && Str::is($pattern, $uri)) {
                    array_push($fields, ...$list);
                }
            }
        }

        return array_values(array_unique($fields));
    }

    /** test seam */
    public static function flush(): void
    {
        self::$entries = [];
    }
}
