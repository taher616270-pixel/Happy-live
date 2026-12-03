<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Facades\Schema;

/**
 * Which columns `users` has on THIS server. A base installed alone has the base columns only; each feature adds its own (a guarded
 * migration in the feature, listed in database/schema/users-columns.json and Modules/<X>/Database/users-columns.json). Code that
 * names a column the base may not have (a select list, a filter) asks here instead of failing on a missing column.
 */
final class UserColumns
{
    /** @var list<string>|null */
    private static ?array $present = null;

    /** @var list<string> test seam: columns that answer "not here" whatever the table has (always empty outside a test) */
    private static array $pretendedAbsent = [];

    public static function has(string $column): bool
    {
        if (self::$pretendedAbsent !== [] && in_array($column, self::$pretendedAbsent, true)) {
            return false;
        }

        return in_array($column, self::present(), true);
    }

    /**
     * Test seam: these columns answer "not here" in has() and existing(), so a test builds the server without a feature's column without dropping
     * anything. Refuses to run outside the tests; Tests\TestCase hands it back in tearDown (forgetPretending()).
     * It covers only the code that asks UserColumns; a direct SchemaProbe::hasColumn('users', ...) still sees the real table.
     *
     * @param  list<string>  $columns
     */
    public static function pretendAbsent(array $columns): void
    {
        if (! app()->runningUnitTests()) {
            throw new \LogicException('UserColumns::pretendAbsent() is for tests only');
        }
        self::$pretendedAbsent = array_values($columns);
    }

    /** what a test's tearDown calls: the columns answer as the table says again */
    public static function forgetPretending(): void
    {
        self::$pretendedAbsent = [];
    }

    /**
     * A select list without the columns this server does not have (an expression passes through).
     *
     * @param  list<string|Expression>  $columns
     * @return list<string|Expression>
     */
    public static function existing(array $columns): array
    {
        return array_values(array_filter($columns, fn ($c) => ! is_string($c) || self::has($c)));
    }

    /**
     * A feature's column on a users query that selects an explicit list (a query that selects the whole row already has it): the column is
     * added once, so a screen names the base columns and each feature adds its own through its slot.
     *
     * @param \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Eloquent\Relations\Relation $query
     */
    public static function ensure($query, string ...$columns): void
    {
        $base = $query->getQuery();
        if ($base instanceof \Illuminate\Database\Eloquent\Builder) {
            $base = $base->getQuery();
        }
        if ($base->columns === null) {
            return;
        }
        foreach ($columns as $column) {
            if (! in_array($column, $base->columns, true)) {
                $query->addSelect($column);
            }
        }
    }

    public static function flush(): void
    {
        self::$present = null;
    }

    /** @return list<string> */
    private static function present(): array
    {
        return self::$present ??= Schema::getColumnListing('users');
    }
}
