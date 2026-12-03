<?php

namespace Modules\Events\Support;

use Modules\Events\Entities\GeneralRole;

/**
 * The starter rules page of a kind of event (general_roles row), written by the add-on of that kind. Create-only and idempotent:
 * a missing row is created; an existing one only gets the columns that are still empty, never an admin's edit.
 *
 * URLs are stored RELATIVE on purpose: GeneralRole::getUrlAttribute() resolves them against the current APP_URL, so every white-label
 * client gets links on its own domain with zero data changes.
 */
final class GeneralRoleDefaults
{
    /** @param array<string,string> $attributes url, desc_en, desc_ar, ... */
    public static function seed(string $type, array $attributes): void
    {
        $role = GeneralRole::firstOrCreate(['type' => $type], $attributes);

        // Existing rows seeded before the H5 pages/translations existed:
        // back-fill only what is still empty, never overwrite admin edits.
        $updates = [];
        foreach ($attributes as $column => $value) {
            if (empty($role->{$column})) {
                $updates[$column] = $value;
            }
        }
        if ($updates !== []) {
            $role->update($updates);
        }
    }
}
