<?php

namespace App\Console\Commands\Audit\Support;

/**
 * The fixed set of query-string shapes every screen is opened with.
 *
 * Fixed, and checked in, because a matrix that is generated or randomised
 * cannot be compared across two runs - and comparing across runs is the entire
 * product here. Adding a cell is a deliberate edit and it invalidates existing
 * baselines by design: the tool will report the new cells as `added`, which is
 * the correct thing for it to say.
 *
 * Why these cells
 * ---------------
 * `plain`   the screen as a person first sees it. Always run first, because
 *           the other cells are gated on what it returns.
 * `page1`   forces laravel-admin down its explicit-page branch: the count query
 *           plus LIMIT/OFFSET, rather than the default path.
 * `filter`  puts a value through Grid\Filter, which is where a grid's WHERE
 *           clause is assembled - and therefore where a scope predicate that
 *           has gone missing shows up.
 * `sort`    exercises the ORDER BY branch, which several controllers build by
 *           hand.
 * `page2`   the second page. GATED - see below.
 *
 * The `filter` cell uses `id`, present on effectively every admin grid, so it
 * is meaningful on the widest possible set of screens rather than only on the
 * few with a named filter.
 *
 * Why `page2` cannot simply be requested
 * --------------------------------------
 * Encore\Admin\Grid\Model::handleInvalidPage() is
 *
 *     if ($paginator->lastPage() && $paginator->currentPage() > $paginator->lastPage()) {
 *         Pjax::respond(redirect($lastPageUrl));
 *     }
 *
 * (vendor/encore/laravel-admin/src/Grid/Model.php:428-437), and Pjax::respond()
 * ends in a bare `exit`. So asking for page 2 of a grid that has one page does
 * not return a redirect - it terminates the PHP process, with exit status 0.
 *
 * That is not hypothetical. The first run of the query tracer died on
 * /admin/trashed-users?page=2 at screen 12, and it took the
 * shutdown guard in PortalProbe to tell the difference between that and a
 * successful run. On this QA schema - rows in roughly 39 of 403 tables - almost
 * every grid has exactly one page, so an ungated page-2 cell would kill nearly
 * every walk.
 *
 * `page2` is therefore only issued when the `plain` response actually
 * advertises a second page. When it does not, the cell is recorded as NOT
 * APPLICABLE: it is excluded from the coverage denominator rather than counted
 * as inspected, because counting a request that was never made as covered is
 * the exact lie these tools exist to prevent.
 */
final class CrawlMatrix
{
    /** Run before everything else; its body gates the conditional cells. */
    public const PRIMARY = 'plain';

    /**
     * @var array<string, array{query: array<string, mixed>, requires: string|null}>
     */
    public const CELLS = [
        'plain'  => ['query' => [],                                              'requires' => null],
        'page1'  => ['query' => ['page' => 1],                                   'requires' => null],
        'filter' => ['query' => ['id' => 1],                                     'requires' => null],
        'sort'   => ['query' => ['_sort' => ['column' => 'id', 'type' => 'desc']], 'requires' => null],
        'page2'  => ['query' => ['page' => 2],                                   'requires' => 'second-page'],
    ];

    /** A cheaper subset for runs that need to be repeatable in minutes, not hours. */
    public const QUICK = ['plain', 'page1', 'filter'];

    /**
     * @param  list<string>|null  $only
     * @return array<string, array{query: array<string, mixed>, requires: string|null}>
     */
    public static function cells(?array $only = null): array
    {
        $cells = $only === null
            ? self::CELLS
            : array_intersect_key(self::CELLS, array_flip($only));

        // The primary cell is the gate for the others, so it is never optional
        // and always comes first.
        return [self::PRIMARY => self::CELLS[self::PRIMARY]] + $cells;
    }

    /**
     * Can this cell be requested against a screen that answered $primaryBody?
     *
     * The only precondition today is "the grid has a second page", detected by
     * the pagination links laravel-admin renders. A grid with one page renders
     * no page=2 link, and asking anyway ends the process.
     */
    public static function isApplicable(string $cell, string $primaryBody): bool
    {
        $requires = self::CELLS[$cell]['requires'] ?? null;

        if ($requires === null) {
            return true;
        }

        if ($requires === 'second-page') {
            return (bool) preg_match('/[?&]page=2(?![0-9])/', $primaryBody);
        }

        return false;
    }

    /** @return array<string, mixed> */
    public static function query(string $cell): array
    {
        return self::CELLS[$cell]['query'] ?? [];
    }
}
