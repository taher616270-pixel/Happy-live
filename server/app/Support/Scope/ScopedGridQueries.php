<?php

namespace App\Support\Scope;

use Illuminate\Support\Collection;

/**
 * The recorded-call queue of an Encore\Admin\Grid\Model once PortalScope::constrain() has put its scope in.
 * The grid model replays its calls flat, in order, so an `or` queued AFTER the scope would bind the scope to
 * the first branch only (`scope AND a OR b`) - a tenant-isolation leak. Refusing it is the fail-closed answer.
 */
class ScopedGridQueries extends Collection
{
    public function push(...$values)
    {
        foreach ($values as $value) {
            if (self::isOrWhere($value)) {
                throw new \LogicException('A top-level orWhere cannot be added to a grid model after PortalScope::constrain(): the scope would only bind its first branch. Group the OR inside one where(function ($q) { ... }).');
            }
        }

        return parent::push(...$values);
    }

    /** Only the or-WHERE family: orderBy/orderByDesc/orderByRaw are not ors. */
    public static function isOrWhere(mixed $queued): bool
    {
        $method = (string) ($queued['method'] ?? '');

        if (preg_match('/^orWhere/i', $method) === 1) {
            return true;
        }

        // where($col, $op, $val, 'or') / whereIn($col, $vals, 'or') ... : the boolean passed as an argument
        if (preg_match('/^where/i', $method) === 1) {
            foreach ((array) ($queued['arguments'] ?? []) as $position => $argument) {
                if ($position >= 2 && is_string($argument) && strtolower($argument) === 'or') {
                    return true;
                }
            }
        }

        return false;
    }
}
