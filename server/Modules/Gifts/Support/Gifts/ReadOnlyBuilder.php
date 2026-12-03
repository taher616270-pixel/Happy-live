<?php

declare(strict_types=1);

namespace Modules\Gifts\Support\Gifts;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * An Eloquent builder on the gift ledger or the gift catalogue that only reads. The gifts feature owns those tables and every write goes
 * through its own services (and the GiftLedger port); a feature that holds one of these can filter, join, aggregate and page, and a write
 * through it is refused loudly. It is still a Builder, so a typed parameter and a clone keep working.
 */
final class ReadOnlyBuilder extends Builder
{
    private function refuse(string $method): never
    {
        throw new LogicException("The gift tables are read-only from here: {$method}() goes through the gifts feature (GiftLedger / its services).");
    }

    public function create(array $attributes = []): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function forceCreate(array $attributes): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function firstOrCreate(array $attributes = [], Closure|array $values = []): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function updateOrCreate(array $attributes, Closure|array $values = []): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function createOrFirst(array $attributes = [], Closure|array $values = []): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function update(array $values): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function delete(): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function forceDelete(): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function increment($column, $amount = 1, array $extra = []): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function decrement($column, $amount = 1, array $extra = []): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function insert(array $values): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function insertGetId(array $values, $sequence = null): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function insertOrIgnore(array $values): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function truncate(): never
    {
        $this->refuse(__FUNCTION__);
    }

    // The writers the Eloquent builder does not define itself but forwards to the query builder through __call: left alone they
    // wrote straight through this class (updateOrInsert, insertUsing, incrementEach measured on the real gift_logs).
    public function updateOrInsert(array $attributes, $values = []): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function insertUsing(array $columns, $query): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function insertOrIgnoreUsing(array $columns, $query): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function incrementEach(array $columns, array $extra = []): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function decrementEach(array $columns, array $extra = []): never
    {
        $this->refuse(__FUNCTION__);
    }

    public function updateFrom(array $values): never
    {
        $this->refuse(__FUNCTION__);
    }

    /** a read-only builder on `$modelClass`'s table (the model's global scopes apply, as on its own query()) */
    public static function on(string $modelClass): self
    {
        $model = new $modelClass();
        $builder = new self($model->newQuery()->getQuery());
        $builder->setModel($model);

        foreach ($model->getGlobalScopes() as $identifier => $scope) {
            $builder->withGlobalScope($identifier, $scope);
        }

        return $builder;
    }
}
