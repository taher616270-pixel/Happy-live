<?php

declare(strict_types=1);

namespace App\Support\NullRelations;

use Illuminate\Database\Eloquent\Builder;

/**
 * The query a base screen's whereHas('order', fn ($q) => $q->where('type', 'live')) builds for a relation that is only a
 * NullRelation. The closure names the FEATURE's columns, but the Null relation has no related table (it stands on its parent's), so
 * running them would fail with "unknown column". Whatever the closure adds is dropped when the query is turned into SQL: nothing
 * exists, whatever it asked. A model method the closure calls (a scope or a macro of the feature's model) is ignored the same way.
 */
final class NullExistenceBuilder extends Builder
{
    public function toBase()
    {
        $base = parent::toBase();
        $base->wheres = [];
        $base->setBindings([], 'where');
        $base->whereRaw('0 = 1');

        return $base;
    }

    public function __call($method, $parameters)
    {
        try {
            return parent::__call($method, $parameters);
        } catch (\BadMethodCallException) {
            return $this;
        }
    }
}
