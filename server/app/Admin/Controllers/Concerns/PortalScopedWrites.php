<?php

namespace App\Admin\Controllers\Concerns;

use App\Support\Scope\PortalScope;
use Encore\Admin\Form;

/**
 * The write side of the portal scope (plan step 5; reads are PortalScopedReads). Every scope-bearing column of a
 * portal form - the area a record lives in, the account tree root it hangs from, a fixed type - is decided
 * by PortalScope on the server and never by the request: a hidden() field only seeds the HTML, the posted value is
 * what reaches the write (see PinsServerAssignedColumns). Forged or out-of-scope values are a 403, and an empty
 * scope is always refused.
 *
 * Column specs for pinScopedColumns():
 *   'area'         the submitted value, validated against the scope (an area-bound account is pinned to its own);
 *                  on edit a form that does not carry the column keeps the stored one
 *   'root'         the account tree root on create, the stored value on edit
 *   anything else  a literal assigned on create, the stored value on edit
 */
trait PortalScopedWrites
{
    /** @param array<string, mixed> $columns column => 'area' | 'root' | literal */
    protected function pinScopedColumns(Form $form, array $columns): void
    {
        $form->saving(function (Form $form) use ($columns) {
            $scope = PortalScope::current();
            $creating = $form->isCreating();

            foreach ($columns as $column => $spec) {
                if ($spec === 'area') {
                    if ($creating || $form->input($column) !== null || request()->has($column)) {
                        $form->$column = $scope->validatedAreaId($form->input($column));
                    } else {
                        $form->$column = $form->model()->getOriginal($column);
                    }

                    continue;
                }

                $form->$column = $creating
                    ? ($spec === 'root' ? $scope->pinnedRoot() : $spec)
                    : $form->model()->getOriginal($column);
            }
        });
    }
}
