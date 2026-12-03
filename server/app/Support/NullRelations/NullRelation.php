<?php

declare(strict_types=1);

namespace App\Support\NullRelations;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * A relation of a base model that a FEATURE would add, answered while that feature is not installed: nothing is related, and no
 * query is made (the related table is the feature's, so there is none to ask). A hasOne-shaped one answers null, a hasMany-shaped
 * one answers an empty collection, with(), whereHas() and withCount() see "none", and any chained builder call answers as an empty
 * result would. The feature's own provider registers the real relation of the same name, and then this one is never made.
 */
final class NullRelation extends Relation
{
    public function __construct(Model $parent, private readonly bool $many)
    {
        parent::__construct($parent->newQueryWithoutScopes(), $parent);
    }

    public function addConstraints(): void
    {
    }

    public function addEagerConstraints(array $models): void
    {
    }

    public function initRelation(array $models, $relation): array
    {
        foreach ($models as $model) {
            $model->setRelation($relation, $this->empty());
        }

        return $models;
    }

    public function match(array $models, Collection $results, $relation): array
    {
        return $models;
    }

    public function getResults()
    {
        return $this->empty();
    }

    public function getEager()
    {
        return $this->related->newCollection();
    }

    public function get($columns = ['*'])
    {
        return $this->related->newCollection();
    }

    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, $columns = ['*'])
    {
        // a closure of the asking screen names the feature's columns: they are dropped (see NullExistenceBuilder), nothing exists
        $none = new NullExistenceBuilder($query->getQuery());
        $none->setModel($query->getModel());

        return $none->select($columns);
    }

    /** a chained builder call keeps chaining; the call that would read answers "nothing" */
    public function __call($method, $parameters)
    {
        return match ($method) {
            'first', 'find', 'firstWhere', 'sole', 'value', 'latest', 'oldest' => null,
            'get', 'all', 'pluck', 'findMany' => $this->related->newCollection(),
            'count', 'sum', 'min', 'max', 'avg', 'average', 'delete', 'update', 'increment', 'decrement' => 0,
            'exists' => false,
            'doesntExist' => true,
            default => $this,
        };
    }

    private function empty(): mixed
    {
        return $this->many ? $this->related->newCollection() : null;
    }
}
