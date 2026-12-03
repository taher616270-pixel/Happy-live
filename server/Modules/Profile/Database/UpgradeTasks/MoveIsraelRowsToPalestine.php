<?php

namespace Modules\Profile\Database\UpgradeTasks;

use App\Contracts\FeatureUpgradeTask;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner order (tracker 162): Israel is not a country anywhere; Palestine (PS) is. The migration 2026_11_02_100000 removes the Israel row but keeps it
 * when another table still points at it. This task finishes the job, once, in one transaction:
 *  - every number column of every BASE TABLE (a view is not touched) that holds a countries.id (a foreign key to countries.id, or named country_id,
 *    *_country_id, old_country) and points at Israel is pointed at Palestine. Where a unique key already holds Palestine for the same owner (a region that
 *    already has Palestine), the Israel link row is the duplicate: it is deleted, never the Palestine one. No other row is deleted;
 *  - the text columns profiles.country, form_requests.country and additional_infos.country: IL / ISR / the flag / Israel become the Palestine one of the same shape;
 *  - then the Israel row goes. A server with no Palestine row turns the Israel row into it in place (same id).
 * People the old migration already cleared to NULL stay NULL: nobody can tell who they were.
 */
class MoveIsraelRowsToPalestine implements FeatureUpgradeTask
{
    private const NAMED = ['country_id', 'booked_country_id', 'old_country'];

    private const INT_TYPES = ['tinyint', 'smallint', 'mediumint', 'int', 'bigint'];

    /** [table, column] of the text columns that carry a country as text */
    private const TEXT_COLUMNS = [['profiles', 'country'], ['form_requests', 'country'], ['additional_infos', 'country']];

    /** Israel text (matched whole, binary, lower/Capitalised/UPPER) => the Palestine one of the same shape */
    private const TEXT_MAP = ['IL' => 'PS', 'ISR' => 'PSE', "\u{1F1EE}\u{1F1F1}" => "\u{1F1F5}\u{1F1F8}", 'Israel' => 'Palestine', "\u{0625}\u{0633}\u{0631}\u{0627}\u{0626}\u{064A}\u{0644}" => "\u{0641}\u{0644}\u{0633}\u{0637}\u{064A}\u{0646}"];

    public function run(): int
    {
        if (! Schema::hasTable('countries')) {
            return 0;
        }
        $ilIds = DB::table('countries')->where(fn ($q) => $q->where('iso', 'IL')->orWhere('iso3', 'ISR'))->pluck('id')->map(fn ($id) => (int) $id)->all();
        $moved = $this->textColumns();
        if ($ilIds === []) {
            return $moved;
        }

        DB::transaction(function () use ($ilIds, &$moved): void {
            $ps = DB::table('countries')->where('iso', 'PS')->orderBy('id')->value('id');
            if ($ps === null) {
                $keep = array_shift($ilIds);
                DB::table('countries')->where('id', $keep)->update($this->asPalestine());
                $ps = $keep;
            }
            $ps = (int) $ps;

            if ($ilIds !== []) {
                foreach ($this->idColumns() as [$table, $column]) {
                    $moved += $this->move($table, $column, $ilIds, $ps);
                }
                DB::table('countries')->whereIn('id', $ilIds)->delete();
            }
        });

        foreach (['filter_countries_list', 'countries_with_supporters', 'countries_hot_supporters_', 'countries_hot_supporters_0', 'header_all_countries', 'countries.enabled.v1'] as $key) {
            Cache::forget($key);
        }

        return $moved + 1;
    }

    /** @return list<array{string,string}> [table, column] of every base table's number column that holds a countries.id */
    private function idColumns(): array
    {
        $cols = DB::table('information_schema.COLUMNS as c')
            ->join('information_schema.TABLES as t', fn ($j) => $j->on('t.TABLE_SCHEMA', '=', 'c.TABLE_SCHEMA')->on('t.TABLE_NAME', '=', 'c.TABLE_NAME'))
            ->where('c.TABLE_SCHEMA', DB::raw('DATABASE()'))->where('t.TABLE_TYPE', 'BASE TABLE')
            ->whereIn('c.DATA_TYPE', self::INT_TYPES)->where('c.TABLE_NAME', '!=', 'countries')
            ->where(fn ($q) => $q->whereIn('c.COLUMN_NAME', self::NAMED)->orWhere('c.COLUMN_NAME', 'like', '%\_country\_id'))
            ->select('c.TABLE_NAME as t', 'c.COLUMN_NAME as c')->get();
        $found = [];
        foreach ($cols as $r) {
            $found[$r->t . '.' . $r->c] = [(string) $r->t, (string) $r->c];
        }
        $fks = DB::table('information_schema.KEY_COLUMN_USAGE as k')
            ->join('information_schema.TABLES as t', fn ($j) => $j->on('t.TABLE_SCHEMA', '=', 'k.TABLE_SCHEMA')->on('t.TABLE_NAME', '=', 'k.TABLE_NAME'))
            ->where('k.TABLE_SCHEMA', DB::raw('DATABASE()'))->where('t.TABLE_TYPE', 'BASE TABLE')
            ->where('k.REFERENCED_TABLE_NAME', 'countries')->where('k.REFERENCED_COLUMN_NAME', 'id')
            ->select('k.TABLE_NAME as t', 'k.COLUMN_NAME as c')->get();
        foreach ($fks as $r) {
            $found[$r->t . '.' . $r->c] = [(string) $r->t, (string) $r->c];
        }

        return array_values($found);
    }

    /** points $table.$column from Israel to Palestine; a row that would duplicate a unique key Palestine already holds is the Israel link: deleted */
    private function move(string $table, string $column, array $ilIds, int $ps): int
    {
        try {
            return DB::transaction(fn () => DB::table($table)->whereIn($column, $ilIds)->update([$column => $ps]));
        } catch (UniqueConstraintViolationException) {
            // one row at a time below
        } catch (\Throwable $e) {
            throw new \RuntimeException("cannot point {$table}.{$column} from Israel to Palestine: " . mb_substr($e->getMessage(), 0, 200), 0, $e);
        }
        $pk = DB::table('information_schema.COLUMNS')->where('TABLE_SCHEMA', DB::raw('DATABASE()'))->where('TABLE_NAME', $table)->where('COLUMN_KEY', 'PRI')->pluck('COLUMN_NAME');
        if ($pk->count() !== 1) {
            throw new \RuntimeException("cannot point {$table}.{$column} from Israel to Palestine: a unique key holds Palestine already and the table has no single primary key");
        }
        $moved = 0;
        foreach (DB::table($table)->whereIn($column, $ilIds)->pluck($pk[0]) as $id) {
            try {
                $moved += DB::transaction(fn () => DB::table($table)->where($pk[0], $id)->update([$column => $ps]));
            } catch (UniqueConstraintViolationException) {
                $moved += DB::table($table)->where($pk[0], $id)->delete();
            }
        }

        return $moved;
    }

    private function textColumns(): int
    {
        $n = 0;
        foreach (self::TEXT_COLUMNS as [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }
            foreach (self::TEXT_MAP as $from => $to) {
                // BINARY: the text collation treats every flag emoji as the same letters, so a plain = would take the Egypt flag for the Israel one
                $variants = array_values(array_unique([$from, strtolower($from), ucfirst(strtolower($from))]));
                $n += DB::table($table)->whereRaw('BINARY `' . $column . '` IN (' . implode(',', array_fill(0, count($variants), 'BINARY ?')) . ')', $variants)->update([$column => $to]);
            }
        }

        return $n;
    }

    /** @return array<string, mixed> the Israel row's columns as Palestine's (only the columns the table has) */
    private function asPalestine(): array
    {
        $flag = is_file(module_path('Profile', 'Resources/public/images/flags/ps.svg')) ? 'images/flags/ps.svg' : null;
        $values = ['iso' => 'PS', 'iso3' => 'PSE', 'e_name' => 'Palestine', 'name' => "\u{0641}\u{0644}\u{0633}\u{0637}\u{064A}\u{0646}", 'phone_code' => '+970', 'flag' => $flag, 'translations' => null];

        return array_filter($values, fn ($v, $col) => Schema::hasColumn('countries', $col), ARRAY_FILTER_USE_BOTH);
    }
}
