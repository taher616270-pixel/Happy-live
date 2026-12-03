<?php

namespace Modules\Levels\Services;

use Modules\Levels\Entities\LevelTier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class LevelTierCollectionBuilderService
{
    protected bool $useCache;
    protected Collection|Builder $query;

    public function __call($method, $arguments)
    {
        $result = $this->query->{$method}(...$arguments);

        if ($result instanceof Builder || $result instanceof Collection) {
            $this->query = $result;
            return $this;
        }

        return $result;
    }

    public function __construct()
    {
        $this->useCache = LevelTier::$useCache;

        $this->query = $this->useCache ? LevelTier::getCached() : LevelTier::query();
    }

    public function where($key, $operator = null, $value = null): static
    {
        if (is_array($key)) {
            foreach ($key as $k => $v) {
                $this->query = $this->query->where($k, $v);
            }
        } else {
            if (func_num_args() === 2) {
                $value = $operator;
                $operator = '=';
            }

            $this->query = $this->query->where($key, $operator, $value);
        }

        return $this;
    }

    public function orderBy($column,string $direction = 'asc'): static
    {
        $this->query =
            $this->useCache ?
                ($direction == 'asc' ? $this->query->sortBy($column) : $this->query->sortByDesc($column))
                : $this->query->orderBy($column, $direction);

        return $this;
    }

    public function orderByDesc($column): static
    {
        return $this->orderBy($column, 'desc');
    }

    public function limit(int $count): static
    {
        $this->query = $this->useCache
            ? $this->query->take($count)
            : $this->query->limit($count);

        return $this;
    }

    public function get()
    {
        return $this->useCache ? collect($this->query->values()) : $this->query->get();
    }

    public function first()
    {
        return $this->query->first();
    }
}
