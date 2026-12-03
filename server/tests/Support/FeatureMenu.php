<?php

namespace Tests\Support;

/**
 * The panel rows a feature plants are declared in its feature.json (slots.panel_menu); the base seeder no longer builds them, so a test database
 * without the feature has no such row. A test that proves "this page is on the sidebar behind this gate" reads the declaration instead.
 */
final class FeatureMenu
{
    /** @var array<string, array{permission: ?string, section: string, module: string}>|null */
    private static ?array $leaves = null;

    /** @return array{permission: ?string, section: string, module: string}|null */
    public static function leaf(string $uri): ?array
    {
        return self::all()[$uri] ?? null;
    }

    /** @return array<string, array{permission: ?string, section: string, module: string}> uri => the leaf */
    public static function all(): array
    {
        if (self::$leaves !== null) {
            return self::$leaves;
        }

        $out = [];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $manifest = json_decode((string) file_get_contents($file), true);
            foreach ((array) ($manifest['slots']['panel_menu'] ?? []) as $section) {
                foreach ((array) ($section['children'] ?? []) as $leaf) {
                    if (isset($leaf['uri'])) {
                        $out[(string) $leaf['uri']] = [
                            'permission' => $leaf['permission'] ?? null,
                            'section' => (string) ($section['title'] ?? ''),
                            'module' => basename(dirname($file)),
                        ];
                    }
                }
            }
        }

        return self::$leaves = $out;
    }
}
