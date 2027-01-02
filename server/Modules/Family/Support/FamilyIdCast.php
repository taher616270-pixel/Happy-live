<?php

namespace Modules\Family\Support;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;

/**
 * users.family_id holds 0 for "no family" (the column's default); a user answers null for it, as the User model's own accessor did
 * before the column became the families'. Registered on User from the families provider (UserExtensions::cast).
 */
final class FamilyIdCast implements CastsAttributes
{
    public function get($model, string $key, $value, array $attributes)
    {
        return $value === 0 ? null : $value;
    }

    public function set($model, string $key, $value, array $attributes)
    {
        return [$key => $value];
    }
}
