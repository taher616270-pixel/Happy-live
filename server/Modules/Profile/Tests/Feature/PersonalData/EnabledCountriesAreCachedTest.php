<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\PersonalData;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Profile\PersonalData\Contracts\CountryCatalog;
use Modules\Profile\PersonalData\Services\EloquentCountryCatalog;
use Modules\Profile\PersonalData\Entities\Country;
use Tests\TestCase;

/** The enabled countries are read once per few minutes, not on every panel page; saving or deleting a country drops the copy. */
final class EnabledCountriesAreCachedTest extends TestCase
{
    use DatabaseTransactions;

    private function queriesFor(callable $call): int
    {
        $n = 0;
        DB::listen(function ($q) use (&$n) { if (str_contains($q->sql, '`countries`')) { $n++; } });
        $call();

        return $n;
    }

    public function test_the_second_read_does_not_touch_the_table_and_a_save_refreshes_it(): void
    {
        Cache::forget(Country::ENABLED_CACHE_KEY);
        $catalog = app(CountryCatalog::class);
        $this->assertInstanceOf(EloquentCountryCatalog::class, $catalog);

        $this->assertSame(1, $this->queriesFor(fn () => $catalog->enabled()), 'cold: one query');
        $this->assertSame(0, $this->queriesFor(fn () => $catalog->enabled()), 'warm: none');

        $country = Country::query()->create(['name' => 'Zzland', 'e_name' => 'Zzland', 'status' => 1, 'iso' => 'ZZ']);
        $this->assertTrue($catalog->enabled()->contains('id', $country->id), 'a saved country is in the list at once');

        $country->update(['status' => 0]);
        $this->assertFalse($catalog->enabled()->contains('id', $country->id), 'a disabled country leaves the list at once');

        $country->delete();
        $this->assertSame(1, $this->queriesFor(fn () => $catalog->enabled()), 'a delete drops the copy too');
    }

    public function test_a_copy_built_from_the_old_rows_before_the_commit_is_dropped_at_the_commit(): void
    {
        $catalog = app(CountryCatalog::class);
        $country = Country::query()->create(['name' => 'Yyland', 'e_name' => 'Yyland', 'status' => 1, 'iso' => 'YY']);
        $this->assertTrue($catalog->enabled()->contains('id', $country->id));
        $stale = $catalog->enabled();

        DB::transaction(function () use ($country, $stale) {
            $country->delete();
            // a request in the same instant, reading the rows as they were before this commit, builds the list again
            Cache::put(Country::ENABLED_CACHE_KEY, $stale, 300);
        });

        $this->assertFalse($catalog->enabled()->contains('id', $country->id), 'the copy built before the commit was kept for the 5 minutes');
    }
}
