<?php

namespace Modules\Gifts\Entities\Builders;

use Modules\Gifts\Support\GiftSummaryCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Paginator;

/**
 * Eloquent's paginate() with its two expensive steps (the count and the page of rows) read
 * through GiftSummaryCache. The key is the query's own SQL and bindings plus the eager loads,
 * columns, page and page size, so nothing that changes the answer can share an entry.
 */
class CachedGiftSummaryBuilder extends Builder
{
    public function paginate($perPage = null, $columns = ['*'], $pageName = 'page', $page = null, $total = null)
    {
        $page = $page ?: Paginator::resolveCurrentPage($pageName);
        $perPage = ($perPage instanceof \Closure ? null : $perPage) ?: $this->model->getPerPage();

        $base = $this->toBase();
        $key = GiftSummaryCache::key('page', $base->toSql(), $base->getBindings(), [
            'with' => array_keys($this->getEagerLoads()),
            'columns' => $columns,
            'page' => (int) $page,
            'per_page' => (int) $perPage,
            'model' => get_class($this->model),
        ]);

        [$total, $results] = GiftSummaryCache::remember($key, function () use ($base, $columns, $page, $perPage) {
            $count = $base->getCountForPagination();

            return [
                $count,
                $count ? $this->forPage($page, $perPage)->get($columns) : $this->model->newCollection(),
            ];
        }, stampsPage: true);

        return $this->paginator($results, $total, $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => $pageName,
        ]);
    }
}
