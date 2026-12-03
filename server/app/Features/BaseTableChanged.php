<?php

declare(strict_types=1);

namespace App\Features;

/**
 * A feature's migration altered something that already existed outside the feature (a column, key, index or
 * trigger of a base table). Thrown by FeatureInstaller::apply() before the module is enabled and before the
 * app_features row exists; the DDL itself cannot be rolled back, so the message tells the operator to restore.
 */
final class BaseTableChanged extends \RuntimeException
{
    /** @param string[] $changes */
    public function __construct(public readonly string $slug, public readonly array $changes)
    {
        parent::__construct(
            "Migration of '{$slug}' changed existing base structure (module NOT enabled, no app_features row). Restore from the backup. "
            . implode('; ', array_slice($changes, 0, 10)),
        );
    }
}
