<?php

namespace Modules\GamesUtd\Tests\Feature\Games;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Games > Wins with no matching bet: only the unmatched lines, the filters, the over-the-limit ones first, one read
 * per page, and the permission.
 */
final class UnmatchedWinScreenTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function employeeWith(array $permissions): Admin
    {
        $tag = 'qa-um-' . uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $id = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }

    private function line(int $uid, string $order, int $coins, bool $matched, bool $over = false, int $type = 3, ?string $at = null): void
    {
        DB::table('f_games_utd__game_win_marks')->insert([
            'user_id' => $uid, 'order_id' => $order, 'game_id' => '101', 'round_id' => 'r-' . $order, 'reward_type' => $type, 'coins' => $coins,
            'source' => 'change', 'matched' => $matched, 'over_limit' => $over, 'created_at' => $at ?? now(),
        ]);
    }

    private function page(string $query = ''): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->employeeWith(['games_utd.browse-unmatched-wins']), 'admin')->get('/admin/unmatched-game-wins' . $query);
    }

    public function test_only_the_wins_with_no_bet_are_listed_and_the_over_limit_ones_come_first(): void
    {
        $u = User::factory()->create(['name' => 'Qa Winner']);
        $this->line($u->id, 'scr-matched', 111, true);
        $this->line($u->id, 'scr-old-small', 222, false);
        $this->line($u->id, 'scr-over-big', 99999, false, true);
        $this->line($u->id, 'scr-new-small', 333, false);

        $html = $this->page()->assertOk()->getContent();

        $this->assertStringNotContainsString('scr-matched', $html, 'a matched win is not on this page');
        $this->assertStringContainsString('Qa Winner', $html);
        $over = strpos($html, 'scr-over-big');
        $this->assertNotFalse($over);
        $this->assertLessThan(strpos($html, 'scr-new-small'), $over, 'the over-the-limit line is above the newer ones');
        $this->assertLessThan(strpos($html, 'scr-old-small'), strpos($html, 'scr-new-small'), 'then newest first');
        $this->assertStringContainsString('pnl-badge--danger', $html);
    }

    public function test_each_filter_narrows_the_list(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->line($a->id, 'flt-a-t3', 100, false, false, 3, '2026-05-01 10:00:00');
        $this->line($a->id, 'flt-a-t5', 900, false, false, 5, '2026-05-10 10:00:00');
        $this->line($b->id, 'flt-b-t3', 500, false, false, 3, '2026-05-20 10:00:00');

        $by = fn (string $q) => $this->page($q)->assertOk()->getContent();

        $h = $by('?user_id=' . $b->id);
        $this->assertStringContainsString('flt-b-t3', $h);
        $this->assertStringNotContainsString('flt-a-t3', $h);

        $h = $by('?reward_type=5');
        $this->assertStringContainsString('flt-a-t5', $h);
        $this->assertStringNotContainsString('flt-a-t3', $h);

        $h = $by('?min_coins=400&max_coins=600');
        $this->assertStringContainsString('flt-b-t3', $h);
        $this->assertStringNotContainsString('flt-a-t5', $h);

        $h = $by('?from=2026-05-05&to=2026-05-15');
        $this->assertStringContainsString('flt-a-t5', $h);
        $this->assertStringNotContainsString('flt-a-t3', $h);
        $this->assertStringNotContainsString('flt-b-t3', $h);
    }

    public function test_a_page_is_one_read_of_30_lines_with_no_query_per_line(): void
    {
        $u = User::factory()->create();
        for ($i = 1; $i <= 45; $i++) {
            $this->line($u->id, 'pg-' . $i, $i, false);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $html = $this->page()->assertOk()->getContent();
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $this->assertStringContainsString('pg-45', $html);
        $this->assertStringContainsString('pg-16', $html);
        $this->assertStringNotContainsString('pg-15', $html, 'the page holds 30 lines');
        $marks = array_filter($queries, fn ($q) => str_contains($q, 'f_games_utd__game_win_marks'));
        $this->assertCount(2, $marks, 'one count and one read of the page, nothing per line');
        $this->assertSame([], array_filter($queries, fn ($q) => preg_match('/from `users` where `id`/i', $q) === 1 && str_contains($q, 'limit 1')), 'a read of users per line');
    }

    public function test_the_page_needs_its_permission(): void
    {
        $this->actingAs($this->employeeWith(['browse-games']), 'admin')->get('/admin/unmatched-game-wins')->assertStatus(403);
    }

    public function test_a_bad_filter_is_refused(): void
    {
        $this->page('?from=not-a-date')->assertStatus(302);
    }
}
