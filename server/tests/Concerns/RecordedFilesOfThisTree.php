<?php

declare(strict_types=1);

namespace Tests\Concerns;

/**
 * A baseline or allowlist that names feature files (Modules/<X>/...) is owed only where the features are on disk: the base on its own has no Modules
 * folder, so its recorded feature files cannot be found. A tree that HAS a Modules folder is held to every recorded file.
 */
final class RecordedFilesOfThisTree
{
    /**
     * @param  list<string>  $paths
     * @return list<string>
     */
    public static function paths(array $paths, string $root): array
    {
        if (is_dir(rtrim($root, '/' . chr(92)) . '/Modules')) {
            return $paths;
        }

        return array_values(array_filter($paths, static fn (string $path): bool => ! str_starts_with($path, 'Modules/')));
    }

    /**
     * @param  array<string,mixed>  $byPath  keyed by a path, or by `path|language|key`
     * @return array<string,mixed>
     */
    public static function byPath(array $byPath, string $root): array
    {
        if (is_dir(rtrim($root, '/' . chr(92)) . '/Modules')) {
            return $byPath;
        }

        return array_filter($byPath, static fn (string $path): bool => ! str_starts_with($path, 'Modules/'), ARRAY_FILTER_USE_KEY);
    }
}
