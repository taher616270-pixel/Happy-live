<?php

namespace Tests\Feature\Search;

use App\Admin\Support\UserSearch;
use App\Models\User;
use App\Support\UserNameSearch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserNameSearchColumnTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_column_follows_the_name_on_create_and_rename(): void
    {
        $u = User::factory()->create(['name' => 'أَحْمَد']);
        $this->assertSame('احمد', DB::table('users')->where('id', $u->id)->value('search_name'));

        $u->update(['name' => 'Sara']);
        $this->assertSame('sara', DB::table('users')->where('id', $u->id)->value('search_name'));
    }

    public function test_backfill_fills_only_the_empty_rows_and_is_safe_to_run_again(): void
    {
        $old = User::factory()->create(['name' => 'فاطمة']);
        $kept = User::factory()->create(['name' => 'Keep']);
        DB::table('users')->where('id', $old->id)->update(['search_name' => null]);
        DB::table('users')->where('id', $kept->id)->update(['search_name' => 'manual']);

        $this->assertGreaterThanOrEqual(1, UserNameSearch::backfill(1));
        $this->assertSame('فاطمه', DB::table('users')->where('id', $old->id)->value('search_name'));
        $this->assertSame('manual', DB::table('users')->where('id', $kept->id)->value('search_name'));
        $this->assertSame(0, UserNameSearch::backfill());
    }

    public function test_the_panel_search_finds_by_the_normalised_name(): void
    {
        $u = User::factory()->create(['name' => 'احمد سميرةاا']);
        $other = User::factory()->create(['name' => 'خالد']);

        $ids = User::query()->where(fn ($q) => UserSearch::match($q, 'أحمد'))->pluck('id')->all();
        $this->assertContains($u->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_a_wildcard_typed_in_the_panel_is_a_plain_character(): void
    {
        $u = User::factory()->create(['name' => 'qazxc']);
        $this->assertNotContains($u->id, User::query()->where(fn ($q) => UserSearch::match($q, 'q%c'))->pluck('id')->all());
    }
}
