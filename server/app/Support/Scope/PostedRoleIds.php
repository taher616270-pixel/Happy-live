<?php

namespace App\Support\Scope;

use App\Support\Ids;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The role ids a portal form posted, each a plain positive id (Ids::one). '5abc' / '05' / '5.9' / an array used to be
 * cast by (int) to a real assignable role and pass the "is it one of ours" check; a malformed entry is a form error.
 */
final class PostedRoleIds
{
    /** @return Collection<int, int> */
    public static function from(mixed $posted): Collection
    {
        return collect((array) $posted)
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(function ($id) {
                $one = Ids::one($id);

                if ($one === null) {
                    throw ValidationException::withMessages(['roles' => trans('admin.deny')]);
                }

                return $one;
            })
            ->values();
    }
}
