<?php

namespace App\Support;

use Illuminate\Support\Collection;

/** The permission checklist of the role forms: category slug => group => permissions (a "x-switch-y" permission groups under "y", any other under the slug without its first part). */
final class PermissionGroups
{
    public static function byCategory(Collection $permissions): array
    {
        $out = [];
        foreach ($permissions->groupBy('category') as $category => $items) {
            $out[$category] = $items->groupBy(function ($permission) {
                if (str_contains($permission->slug, '-switch-')) {
                    return explode('-switch-', $permission->slug)[1];
                }
                $parts = explode('-', $permission->slug);
                array_shift($parts);

                return implode('-', $parts);
            });
        }

        return $out;
    }
}
