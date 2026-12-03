<?php

declare(strict_types=1);

namespace App\Support\Seeding;

use Nwidart\Modules\Facades\Module;

/**
 * The seeders `db:seed` runs for the features: every enabled module's own list (feature.json slots.data.seeders, the same list
 * feature:install runs), a feature after the features it requires. The base names no feature: a base installed alone runs none, a
 * build with every module on runs them all.
 */
final class EnabledFeatureSeeders
{
    /** @return list<class-string> */
    public static function list(): array
    {
        $manifests = [];
        foreach (Module::allEnabled() as $module) {
            $file = $module->getPath() . '/feature.json';
            $manifest = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            if (is_array($manifest) && is_string($manifest['slug'] ?? null)) {
                $manifests[$manifest['slug']] = $manifest;
            }
        }
        ksort($manifests);

        $ordered = [];
        $visit = function (string $slug) use (&$visit, &$ordered, $manifests): void {
            if (isset($ordered[$slug]) || ! isset($manifests[$slug])) {
                return;
            }
            $ordered[$slug] = false;   // on the path: a cycle stops here instead of looping
            $needs = (array) ($manifests[$slug]['requires'] ?? []);
            if (is_string($manifests[$slug]['parent'] ?? null)) {
                $needs[] = $manifests[$slug]['parent'];
            }
            foreach ($needs as $need) {
                $visit(explode('@', (string) $need)[0]);
            }
            unset($ordered[$slug]);
            $ordered[$slug] = true;
        };
        foreach (array_keys($manifests) as $slug) {
            $visit($slug);
        }

        $seeders = [];
        foreach (array_keys($ordered) as $slug) {
            foreach ((array) ($manifests[$slug]['slots']['data']['seeders'] ?? []) as $seeder) {
                if (is_string($seeder) && class_exists($seeder)) {
                    $seeders[] = $seeder;
                }
            }
        }

        return $seeders;
    }
}
