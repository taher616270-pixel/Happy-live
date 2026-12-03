<?php

namespace App\Admin\Controllers\Concerns;

use App\Support\Scope\PortalScope;

/**
 * The read-side scope hooks every portal trait used to leave abstract, answered once (portal scope plan,
 * step 3). Every scoped-portal account and a platform account differ only in WHICH areas
 * PortalScope::current() returns; the predicate is the same whereIn, so the twin controllers' identical-but-for-
 * one-expression overrides are redundant and can be deleted (they still win while they exist: a class method
 * beats a trait method, and tests/Feature/Portal/PortalScopedReadsParityTest proves each override returns the
 * same rows as this default).
 *
 * One deliberate difference from the old area overrides: an account with NO area (a sub account whose row
 * carries none) used to produce `where area column IS NULL`; it now sees nothing ([0] - fail closed).
 */
trait PortalScopedReads
{
    /** Dashboard queries: rows (or owners) of the portal's areas. */
    protected function constrainAreaScope($query, ?string $column = null)
    {
        return PortalScope::current()->constrain($query, $column);
    }
}
