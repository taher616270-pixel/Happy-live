<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Nwidart\Modules\Facades\Module;

/**
 * Which permissions a role form offers: the base's, and a feature's only while that feature is installed - a base
 * installed alone shows the base's permission groups only, each feature adds its own group when it is installed. A permission is kept when it is the base's own, or when ANY module that owns it is enabled. Ownership is
 * read from the features: slots.panel_permissions of every Modules/<Folder>/feature.json and the permission rows a feature recorded in
 * feature_panel_rows when it was installed. A permission no feature declares is offered only when it is the base's own (the base seeders'
 * tree, PermissionTypeSeeder::baseSlugs): a stale row a feature that is gone, or that never was here, left behind is offered nowhere. A server
 * keeps every row in its table; this only decides what a role form draws.
 */
final class BasePermissions
{
    /** @var array<string, list<string>>|null permission slug => the module folders that own it */
    private static ?array $owners = null;

    /** @return array<string, list<string>> */
    public static function owners(): array
    {
        if (self::$owners !== null) {
            return self::$owners;
        }
        $owners = $moduleOfSlug = [];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $manifest = json_decode((string) file_get_contents($file), true);
            if (! is_array($manifest)) {
                continue;
            }
            $module = basename(dirname($file));
            $moduleOfSlug[(string) ($manifest['slug'] ?? $module)] = $module;
            foreach ((array) ($manifest['slots']['panel_permissions'] ?? []) as $gate) {
                if (is_array($gate) && is_string($gate['key'] ?? null)) {
                    $owners[$gate['key']][] = $module;
                }
            }
        }
        try {
            $recorded = DB::table('feature_panel_rows')->where('kind', 'permission')->get(['feature_slug', 'ref_key']);
        } catch (\Throwable) {
            $recorded = collect();   // no table yet (a cold boot): the manifests alone answer
        }
        foreach ($recorded as $r) {
            if (isset($moduleOfSlug[$r->feature_slug])) {
                $owners[(string) $r->ref_key][] = $moduleOfSlug[$r->feature_slug];
            }
        }

        return self::$owners = array_map(static fn (array $m): array => array_values(array_unique($m)), $owners);
    }

    /** tests and the installer: the features changed, read them again */
    public static function forgetOwners(): void
    {
        self::$owners = null;
    }

    /**
     * @template T of object{slug: string}
     * @param  Collection<int, T>  $permissions
     * @param  null|callable(string):bool  $enabled  whether a module is installed (the module registry by default)
     * @return Collection<int, T> the ones a role form offers
     */
    public static function offered(Collection $permissions, ?callable $enabled = null): Collection
    {
        $enabled ??= static fn (string $m): bool => Module::has($m) && Module::isEnabled($m);
        $owners = self::owners();
        $retired = array_flip(\App\Support\FeatureRegistrations::retiredPermissionSlugs());
        $base = null;

        return $permissions->filter(static function ($permission) use ($owners, $enabled, $retired, &$base): bool {
            if (isset($retired[(string) $permission->slug])) {
                return false;   // a feature that is installed retired this permission: nobody can be given it any more
            }
            $own = $owners[(string) $permission->slug] ?? null;
            if ($own === null) {
                return isset(($base ??= \Database\Seeders\PermissionTypeSeeder::baseSlugs())[(string) $permission->slug]);
            }
            foreach ($own as $module) {
                if ($enabled($module)) {
                    return true;
                }
            }

            return false;
        })->values();
    }
}
