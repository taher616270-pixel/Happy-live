<?php

declare(strict_types=1);

namespace App\Support\Media;

/**
 * Where a FEATURE tells media:audit-types which of its tables hold a media file and the *_type column that names its kind.
 * The command used to list every feature model itself; now each feature registers its own rows from its provider:
 *
 *   MediaAuditTargets::register;
 *
 * A server without the feature has no row, so the audit never names a model that is not there. The same owner registering the
 * same (table, file column) again replaces quietly (a provider booting twice in one process); another owner taking it is a
 * LogicException at boot.
 */
final class MediaAuditTargets
{
    /** @var array<string, array<string, array{0:string,1:string,2:string,3:string,owner:string}>> table => fileColumn => row */
    private static array $targets = [];

    public static function register(string $table, string $fileColumn, string $typeColumn, string $context, string $modelClass, string $owner): void
    {
        foreach ([$table, $fileColumn, $typeColumn, $context, $modelClass, $owner] as $part) {
            if ($part === '') {
                throw new \InvalidArgumentException('MediaAuditTargets: an empty part in ' . json_encode([$table, $fileColumn, $typeColumn, $context, $modelClass, $owner]));
            }
        }
        $taken = self::$targets[$table][$fileColumn] ?? null;
        if ($taken !== null && $taken['owner'] !== $owner) {
            throw new \LogicException("MediaAuditTargets: {$table}.{$fileColumn} is already registered by '{$taken['owner']}' (second registration by '{$owner}')");
        }

        self::$targets[$table][$fileColumn] = [$fileColumn, $typeColumn, $context, ltrim($modelClass, '\\'), 'owner' => $owner];
    }

    /** @return array<string, list<array{0:string,1:string,2:string,3:string}>> table => [[fileColumn, typeColumn, context, modelClass], ...] in registration order */
    public static function all(): array
    {
        $out = [];
        foreach (self::$targets as $table => $rows) {
            foreach ($rows as $row) {
                $out[$table][] = [$row[0], $row[1], $row[2], $row[3]];
            }
        }

        return $out;
    }

    public static function flush(): void
    {
        self::$targets = [];
    }
}
