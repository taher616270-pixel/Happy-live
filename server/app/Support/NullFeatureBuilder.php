<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/** a builder that never runs: every read is the empty answer */
class NullFeatureBuilder extends Builder
{
    public function get($columns = ['*'])
    {
        return $this->getModel()->newCollection();
    }

    public function first($columns = ['*'])
    {
        return null;
    }

    public function find($id, $columns = ['*'])
    {
        return is_array($id) ? $this->getModel()->newCollection() : null;
    }

    public function count($columns = '*')
    {
        return 0;
    }

    public function exists()
    {
        return false;
    }

    public function pluck($column, $key = null)
    {
        return collect();
    }

    public function value($column)
    {
        return null;
    }

    public function sum($column)
    {
        return 0;
    }

    public function create(array $attributes = [])
    {
        throw $this->absent('create');
    }

    public function forceCreate(array $attributes)
    {
        throw $this->absent('forceCreate');
    }

    public function insert(array $values)
    {
        throw $this->absent('insert');
    }

    public function insertGetId(array $values, $sequence = null)
    {
        throw $this->absent('insertGetId');
    }

    public function update(array $values)
    {
        throw $this->absent('update');
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw $this->absent('upsert');
    }

    public function delete()
    {
        throw $this->absent('delete');
    }

    public function forceDelete()
    {
        throw $this->absent('forceDelete');
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        throw $this->absent('increment');
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw $this->absent('decrement');
    }

    private function absent(string $write): \LogicException
    {
        return new \LogicException('the feature is not installed: ' . $write . ' on its model has nowhere to write');
    }
}
