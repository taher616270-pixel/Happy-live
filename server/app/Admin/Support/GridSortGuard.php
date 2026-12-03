<?php

namespace App\Admin\Support;

use Encore\Admin\Grid;
use Illuminate\Http\Request;

/**
 * Encore\Admin\Grid\Model::setSort() builds ORDER BY straight from the
 * `_sort` query parameter:
 *
 *   orderByRaw("CAST({$_sort[column]} AS {$_sort[cast]}) {$_sort[type]}")
 *   ...
 *   new Expression("JSON_EXTRACT({$col}, '$.{$parts}')")   // dotted json column
 *
 * None of `column`, `cast` or `type` is bound or validated, so every
 * laravel-admin grid - admin panel and every portal (tenant /
 * entity) alike - is a SQL-injection sink reachable by any logged-in
 * low-permission account.
 *
 * Grid hard-codes `new Model(...)` in its constructor, so the Model subclass the
 * issue proposes cannot be bound, and render() builds the query before any hook
 * that could see the grid's columns runs - so a per-grid "declared ->sortable()"
 * allow-list cannot be enforced from application code (see the report note).
 *
 * What can be enforced airtight is the shape of the three fields, at the one
 * point every grid shares: Grid::init fires inside the Grid constructor, before
 * the query is built and before render()/export ever call setSort(). Here we
 * scrub `_sort` on the request so the raw builders can only ever receive an
 * identifier-shaped column, an allow-listed CAST target, and asc|desc - which
 * is exactly the set legitimate sort links emit. Anything else is dropped and
 * the grid falls back to its own default order (no 500).
 *
 * Code that merges `_sort` into the request after the Grid is constructed bypasses this guard.
 */
class GridSortGuard
{
    /** MySQL CAST/CONVERT target types laravel-admin's ->sortable($cast) emits. */
    private const ALLOWED_CASTS = [
        'SIGNED', 'UNSIGNED', 'DECIMAL', 'CHAR', 'BINARY',
        'DATE', 'DATETIME', 'TIME',
    ];

    /** table / relation / json path: identifiers and dots only. */
    private const COLUMN_PATTERN = '/\A[A-Za-z0-9_]+(?:\.[A-Za-z0-9_]+)*\z/D';

    public static function register(): void
    {
        Grid::init(function (Grid $grid) {
            self::scrub(request(), $grid->model()->getSortName());
        });
    }

    /**
     * setSort() reads request($key), i.e. all(): input() - where the input
     * source (JSON body when the request is JSON, even on GET, otherwise the
     * form body, or the query on GET) wins over the query string - overlaid with
     * uploaded files. Sanitize the effective input value, write it back to every
     * bag that carries the key, and drop the key from the uploaded files (a sort
     * is never a file), so no source the vendor code reads still holds raw input.
     */
    private static function scrub(Request $request, string $key): void
    {
        $bags = [$request->query, $request->request];
        if ($request->isJson()) {
            $bags[] = $request->json();
        }

        $present = $request->files->has($key);
        foreach ($bags as $bag) {
            $present = $present || $bag->has($key);
        }
        if (!$present) {
            return;
        }

        $request->files->remove($key);
        // allFiles() memoises the converted files; forget it so all() re-reads the bag.
        (fn () => $this->convertedFiles = null)->call($request);

        $clean = self::clean($request->input($key));

        foreach ($bags as $bag) {
            if ($clean === null) {
                $bag->remove($key);
            } else {
                $bag->set($key, $clean);
            }
        }
    }

    /** @return array|null the safe sort, or null when it must be dropped */
    private static function clean($sort): ?array
    {
        if (!is_array($sort)) {
            return null;
        }

        $column = $sort['column'] ?? null;
        if (!is_string($column) || !preg_match(self::COLUMN_PATTERN, $column)) {
            return null;
        }

        $type = $sort['type'] ?? null;
        if (!is_string($type) || !in_array(strtolower($type), ['asc', 'desc'], true)) {
            return null;
        }

        $clean = ['column' => $column, 'type' => strtolower($type)];

        $cast = $sort['cast'] ?? null;
        if (is_string($cast) && in_array(strtoupper($cast), self::ALLOWED_CASTS, true)) {
            $clean['cast'] = strtoupper($cast);
        }

        return $clean;
    }
}
