<?php

declare(strict_types=1);

namespace Modules\Vip\Support\NullPorts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

/**
 * The empty product list a server without the store hands out: it can be chained like any query (a store add-on narrows it) and every way
 * of reading it answers "nothing" WITHOUT touching the database, because there is no wares table on a server without the store.
 */
final class NoWareBuilder extends Builder
{
    public function get($columns = ['*']): Collection
    {
        return $this->getModel()->newCollection();
    }

    public function first($columns = ['*'])
    {
        return null;
    }

    public function find($id, $columns = ['*'])
    {
        return is_array($id) || $id instanceof \Illuminate\Contracts\Support\Arrayable ? $this->getModel()->newCollection() : null;
    }

    public function pluck($column, $key = null): \Illuminate\Support\Collection
    {
        return collect();
    }

    public function paginate($perPage = null, $columns = ['*'], $pageName = 'page', $page = null, $total = null): LengthAwarePaginator
    {
        $perPage = (int) ($perPage ?: 15);

        return new LengthAwarePaginator([], 0, $perPage, Paginator::resolveCurrentPage($pageName), ['path' => Paginator::resolveCurrentPath(), 'pageName' => $pageName]);
    }

    public function count($columns = '*'): int
    {
        return 0;
    }

    public function exists(): bool
    {
        return false;
    }

    public function doesntExist(): bool
    {
        return true;
    }

    public function sum($column): int
    {
        return 0;
    }

    public function max($column)
    {
        return null;
    }

    public function min($column)
    {
        return null;
    }

    public function avg($column)
    {
        return null;
    }

    public function value($column)
    {
        return null;
    }
}
