<?php

declare(strict_types=1);

namespace App\Features;

use Illuminate\Support\Facades\Artisan;

/**
 * A feature slug is also the artisan namespace of its commands (`<slug>:...`, enforced for schedules and preflights).
 * The reserved list in FeatureRegistry cannot know every command of the base, vendor packages and other modules, so
 * the check is made against what is REGISTERED when the plan is made: a slug is refused when a command named
 * `<slug>:*` already exists that is not defined inside the feature's own module namespace.
 */
final class ArtisanNamespaces
{
    /** @return string[] command names that already live under "<slug>:" and are not the module's own */
    public static function foreign(string $slug, string $moduleNamespace): array
    {
        $own = rtrim($moduleNamespace, '\\') . '\\';
        $out = [];
        foreach ((array) Artisan::all() as $name => $command) {
            // an alias (the old name of a renamed command) is listed under its own key but is the same command: not a new name
            if ($command->getName() !== (string) $name) {
                continue;
            }
            if (str_starts_with((string) $name, $slug . ':') && ! str_starts_with(get_class($command), $own)) {
                $out[] = (string) $name;
            }
        }
        sort($out);

        return $out;
    }

    /** the PHP namespace a module's code must live in: the manifest's own (validated to be inside Modules\) or Modules\<folder> */
    public static function moduleNamespace(array $manifest, string $folder): string
    {
        $ns = $manifest['namespace'] ?? null;

        $own = 'Modules\\' . $folder;

        // only the module's own namespace, or one under it, is trusted (the validator says so too): another module's
        // namespace, or Modules\ alone, would make that module's commands look like this one's
        return is_string($ns) && ($ns === $own || str_starts_with($ns, $own . '\\')) ? $ns : $own;
    }
}
