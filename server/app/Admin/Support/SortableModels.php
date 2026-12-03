<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Closure;

/**
 * Drag-and-drop ordering of a panel grid: a feature registers its model, the permission_name of its controller and, when its readers
 * cache the list, what to forget after a reorder. The base's sort route only reorders models that were registered here (or listed in
 * OctaneGridSortableController itself).
 */
final class SortableModels
{
    /** @var array<class-string, array{permission: string, invalidate: ?Closure}> */
    private static array $models = [];

    public static function register(string $modelClass, string $permissionName, ?Closure $invalidate = null): void
    {
        self::$models[$modelClass] = ['permission' => $permissionName, 'invalidate' => $invalidate];
    }

    /** @return array<class-string, string> model class => permission_name */
    public static function permissions(): array
    {
        return array_map(fn (array $m): string => $m['permission'], self::$models);
    }

    public static function invalidate(string $modelClass): bool
    {
        $closure = self::$models[$modelClass]['invalidate'] ?? null;
        if ($closure === null) {
            return false;
        }
        $closure();

        return true;
    }

    public static function flush(): void
    {
        self::$models = [];
    }
}
