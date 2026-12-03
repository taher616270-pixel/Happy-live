<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * the country list ships without Israel. The seeder no longer carries it; this removes the row from a server that
 * already has it. Every user whose country it was gets no country (NULL), so a server that makes the country required asks them again.
 *
 * The row is deleted only when nothing outside the users still points at it (another feature's table with a country_id column, whose
 * foreign key may cascade): then it is left in place and logged, never a cascade. Nothing else is touched; running it again changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('countries')) {
            return;
        }
        $ids = DB::table('countries')
            ->where(fn ($q) => $q->where('iso', 'IL')->orWhere('iso3', 'ISR'))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return;
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'country_id')) {
            DB::table('users')->whereIn('country_id', $ids)->update(['country_id' => null]);
        }

        $holders = [];
        $tables = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', DB::raw('DATABASE()'))->where('COLUMN_NAME', 'country_id')
            ->whereNotIn('TABLE_NAME', ['users', 'countries'])->pluck('TABLE_NAME');
        foreach ($tables as $table) {
            if (DB::table($table)->whereIn('country_id', $ids)->exists()) {
                $holders[] = $table;
            }
        }
        if ($holders !== []) {
            Log::warning('profile: Israel stays in countries, still used by ' . implode(', ', $holders));

            return;
        }

        DB::table('countries')->whereIn('id', $ids)->delete();
        foreach (['filter_countries_list', 'countries_with_supporters', 'countries_hot_supporters_', 'countries_hot_supporters_0', 'header_all_countries'] as $key) {
            \Cache::forget($key);
        }
    }

    public function down(): void
    {
        // nothing to undo: a removed country is added back by the seeder only if it is in the list again
    }
};
