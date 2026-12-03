<?php

declare(strict_types=1);

namespace App\Support;

use Nwidart\Modules\Facades\Module;

/**
 * Which module each legacy app_features switch belongs to (the switches that exist since before a feature carried its own
 * feature.json). A switch of a module that is not installed is CLOSED: the routes it gates answer 403, app-check does not list
 * it, and AppFeatureSeeder plants no row for it. A full build has every module on, so nothing changes there.
 */
final class FeatureSwitchModules
{
    /** @var array<string, string>|null */
    private static ?array $moduleOf = null;

    /**
     * slug => module, read from the features themselves: a feature.json that carries a switch from before it had its own names lists it in
     * "legacy_switches". The base names no feature.
     *
     * @return array<string, string>
     */
    public static function moduleOf(): array
    {
        if (self::$moduleOf !== null) {
            return self::$moduleOf;
        }
        $map = [];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $manifest = json_decode((string) file_get_contents($file), true);
            foreach ((array) ($manifest['legacy_switches'] ?? []) as $slug) {
                if (is_string($slug)) {
                    $map[$slug] = basename(dirname($file));
                }
            }
        }

        return self::$moduleOf = $map;
    }

    /** @var array<string, string>|null feature slug => module folder, read from every feature.json on disk */
    private static ?array $moduleOfSlug = null;

    /** false when a feature of this slug is on disk and its module is not installed and enabled; a name that is no feature (the base, a test) is open */
    public static function featureInstalled(string $slug, ?callable $installed = null): bool
    {
        if (self::$moduleOfSlug === null) {
            self::$moduleOfSlug = [];
            foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
                $manifest = json_decode((string) file_get_contents($file), true);
                if (is_string($manifest['slug'] ?? null)) {
                    self::$moduleOfSlug[$manifest['slug']] = basename(dirname($file));
                }
            }
        }
        $module = self::$moduleOfSlug[$slug] ?? null;
        $installed ??= static fn (string $m): bool => Module::has($m) && Module::isEnabled($m);

        return $module === null || $installed($module);
    }

    /** false only when the slug is a legacy switch whose module is not installed (every other slug: true) */
    public static function moduleInstalled(string $slug, ?callable $installed = null): bool
    {
        $module = self::moduleOf()[$slug] ?? null;
        $installed ??= static fn (string $m): bool => Module::has($m) && Module::isEnabled($m);

        return $module === null || $installed($module);
    }
}
