<?php

namespace Modules\AgencyApp\Tests\Feature\Roles;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** agencies:sync-role-labels: a dry run by default (counts, writes nothing), --apply writes each label from its roles */
final class SyncRoleLabelsCommandTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_dry_run_writes_nothing_and_apply_writes_the_labels(): void
    {
        $charge = (int) User::factory()->create()->id;
        DB::table('users')->where('id', $charge)->update(['type_user' => 2, 'agency_id' => 0, 'is_host' => 1]);
        Schema::disableForeignKeyConstraints();
        DB::table('agencies')->insert(['name' => 'QA-SYNC-' . uniqid(), 'type' => 2, 'country_id' => 0, 'app_owner_id' => $charge, 'coins' => 0, 'phone' => '1', 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Schema::enableForeignKeyConstraints();

        $this->artisan('agencies:sync-role-labels')->expectsOutputToContain('type_user 2 -> 3')->assertSuccessful();
        $this->assertSame([2, 1], array_map('intval', array_values((array) DB::table('users')->where('id', $charge)->first(['type_user', 'is_host']))), 'a dry run writes nothing');

        $this->artisan('agencies:sync-role-labels', ['--apply' => true])->assertSuccessful();
        $this->assertSame([3, 0], array_map('intval', array_values((array) DB::table('users')->where('id', $charge)->first(['type_user', 'is_host']))));
    }

    /**
     * --chunk reads the users that many at a time, and the count and the writes span every chunk (Omar 11-15: no test ran it). Two users
     * labelled wrongly are the last two ids; a chunk of every row but one puts them in two chunks.
     */
    public function test_the_chunks_count_and_write_every_user_across_them(): void
    {
        $wrong = [];
        foreach ([1, 2] as $i) {
            $id = (int) User::factory()->create()->id;
            DB::table('users')->where('id', $id)->update(['type_user' => 2, 'agency_id' => 0, 'is_host' => 1, 'is_bd' => 0]);
            $wrong[] = $id;
        }
        $this->assertSame($wrong, DB::table('users')->orderByDesc('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->reverse()->values()->all(), 'they are the last two ids');
        $chunk = DB::table('users')->count() - 1;
        $total = function (array $options): int {
            Artisan::call('agencies:sync-role-labels', $options);
            $this->assertSame(1, preg_match('/: (\d+) user\(s\)/', Artisan::output(), $m), Artisan::output());

            return (int) $m[1];
        };

        $whole = $total(['--chunk' => $chunk + 10]);
        $this->assertGreaterThanOrEqual(2, $whole);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $chunked = $total(['--chunk' => $chunk]);
        $reads = array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => str_contains($q, 'from `users`') && str_contains($q, 'limit ' . $chunk));
        DB::disableQueryLog();
        $this->assertGreaterThanOrEqual(2, count($reads), 'the users are read ' . $chunk . ' at a time');
        $this->assertSame($whole, $chunked, 'the count spans every chunk');

        $total(['--chunk' => $chunk, '--apply' => true]);
        foreach ($wrong as $id) {
            $this->assertSame([0, 0], array_map('intval', array_values((array) DB::table('users')->where('id', $id)->first(['type_user', 'is_host']))), "user {$id} written");
        }
        $this->assertSame(0, $total(['--chunk' => $chunk]), 'nothing is left to write after the chunked --apply');
    }
}
