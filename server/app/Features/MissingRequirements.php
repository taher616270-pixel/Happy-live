<?php

declare(strict_types=1);

namespace App\Features;

/**
 * The features a feature needs (`requires`, the parent of an add-on, and what those need in turn) whose folder is not on this server. The registry leaves
 * such a feature out at boot, so an update does not touch it: feature:upgrade, the seeders of an update and the owned columns all ask here.
 * A feature that is on disk and switched off is not missing.
 */
final class MissingRequirements
{
    /**
     * @param array<string,array> $onDisk slug => manifest of every feature on disk
     * @return list<string> slugs
     */
    public static function of(string $slug, array $onDisk): array
    {
        $missing = [];
        $seen = [$slug => true];
        $queue = [$slug];
        while ($queue !== []) {
            $m = $onDisk[array_shift($queue)];
            $needs = array_filter((array) ($m['requires'] ?? []), static fn ($r): bool => is_string($r) && ! str_starts_with($r, 'base:'));
            if (($m['kind'] ?? null) === 'addon' && is_string($m['parent'] ?? null)) {
                $needs[] = $m['parent'];
            }
            foreach ($needs as $need) {
                $need = RequiresVersions::split($need)[0];
                if (isset($seen[$need])) {
                    continue;
                }
                $seen[$need] = true;
                if (isset($onDisk[$need])) {
                    $queue[] = $need;
                } else {
                    $missing[] = $need;
                }
            }
        }

        return $missing;
    }
}
