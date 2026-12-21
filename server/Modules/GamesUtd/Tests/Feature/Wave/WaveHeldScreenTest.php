<?php

namespace Modules\GamesUtd\Tests\Feature\Wave;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Entities\StudioFlow;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Games > Held studio wins: only the held lines, newest first, each with its two buttons; the permission is
 * `edit-games`.
 */
final class WaveHeldScreenTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function employeeWith(array $permissions): Admin
    {
        $tag = 'qa-held-' . uniqid();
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

    private function line(User $u, string $status, int $amount, int $credited, int $held, ?string $reason = 'single_cap', ?string $at = null): int
    {
        return (int) DB::table('f_games_utd__wave_flows')->insertGetId([
            'studio' => 2, 'user_id' => $u->id, 'session_id' => 1, 'type' => 2, 'raw_amount' => (string) $amount, 'amount' => $amount, 'credited' => $credited,
            'held' => $held, 'status' => $status, 'reason' => $reason, 'ip' => '203.0.113.9', 'created_at' => $at ?? now(),
        ]);
    }

    private function coins(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function admin(): Admin
    {
        return $this->employeeWith(['edit-games']);
    }

    public function test_only_the_held_lines_are_listed_newest_first_with_player_amount_reason_and_time(): void
    {
        $u = User::factory()->create(['name' => 'Qa Holder']);
        $old = $this->line($u, StudioFlow::HELD, 700, 0, 700, 'single_cap', now()->subHour());
        $new = $this->line($u, StudioFlow::HELD, 1234, 34, 1200, 'studio_hour_cap');
        $applied = $this->line($u, StudioFlow::APPLIED, 555, 555, 0, null);
        $released = $this->line($u, StudioFlow::RELEASED, 666, 0, 666);

        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/game-studio-held')->assertOk()->getContent();

        $this->assertStringContainsString('Qa Holder', $html);
        $this->assertStringContainsString('1,200', $html);
        $this->assertStringContainsString('700', $html);
        $this->assertStringContainsString('203.0.113.9', $html);
        $this->assertTrue(
            str_contains($html, __('games_utd::studio.reason_studio_hour_cap', [], 'en')) || str_contains($html, __('games_utd::studio.reason_studio_hour_cap', [], 'ar')),
            'the reason is shown as words, in the panel\'s language',
        );
        $this->assertStringContainsString('name="id" value="' . $new . '"', $html);
        $this->assertLessThan(strpos($html, 'name="id" value="' . $old . '"'), strpos($html, 'name="id" value="' . $new . '"'), 'newest first');
        $this->assertStringNotContainsString('name="id" value="' . $applied . '"', $html);
        $this->assertStringNotContainsString('name="id" value="' . $released . '"', $html, 'a settled line is not offered again');
    }

    public function test_paying_from_the_screen_adds_the_coins_once_and_a_double_press_adds_nothing(): void
    {
        $u = User::factory()->create();
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => 100]);
        $id = $this->line($u, StudioFlow::HELD, 700, 0, 700);
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->post('/admin/game-studio-held/release', ['id' => $id])->assertRedirect();
        $this->actingAs($admin, 'admin')->post('/admin/game-studio-held/release', ['id' => $id])->assertRedirect();

        $this->assertSame(800, $this->coins($u));
        $line = StudioFlow::find($id);
        $this->assertSame([StudioFlow::RELEASED, (int) $admin->id], [$line->status, (int) $line->resolved_by]);
        $this->assertNotNull($line->resolved_at);
    }

    public function test_leaving_unpaid_from_the_screen_moves_nothing_and_keeps_the_note(): void
    {
        $u = User::factory()->create();
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => 100]);
        $id = $this->line($u, StudioFlow::HELD, 700, 0, 700);
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->post('/admin/game-studio-held/decline', ['id' => $id, 'note' => 'forged'])->assertRedirect();

        $this->assertSame(100, $this->coins($u));
        $line = StudioFlow::find($id);
        $this->assertSame([StudioFlow::DECLINED, 'forged', (int) $admin->id], [$line->status, $line->note, (int) $line->resolved_by]);
    }

    public function test_a_line_that_is_not_held_cannot_be_paid_from_the_screen(): void
    {
        $u = User::factory()->create();
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => 100]);
        $applied = $this->line($u, StudioFlow::APPLIED, 555, 555, 0, null);
        $declined = $this->line($u, StudioFlow::DECLINED, 666, 0, 666);

        foreach ([$applied, $declined] as $id) {
            $this->actingAs($this->admin(), 'admin')->post('/admin/game-studio-held/release', ['id' => $id])->assertRedirect();
        }

        $this->assertSame(100, $this->coins($u));
        $this->assertSame(StudioFlow::DECLINED, StudioFlow::find($declined)->status);
    }

    public function test_without_the_permission_nothing_is_shown_or_paid(): void
    {
        $u = User::factory()->create();
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => 100]);
        $id = $this->line($u, StudioFlow::HELD, 700, 0, 700);
        $other = $this->employeeWith(['browse-games']);

        $this->actingAs($other, 'admin')->get('/admin/game-studio-held')->assertStatus(403);
        $this->actingAs($other, 'admin')->post('/admin/game-studio-held/release', ['id' => $id])->assertStatus(403);
        $this->actingAs($other, 'admin')->post('/admin/game-studio-held/decline', ['id' => $id])->assertStatus(403);

        $this->assertSame(100, $this->coins($u));
        $this->assertSame(StudioFlow::HELD, StudioFlow::find($id)->status);
    }

    public function test_a_bad_id_is_refused(): void
    {
        $this->actingAs($this->admin(), 'admin')->post('/admin/game-studio-held/release', ['id' => 'x'])->assertStatus(302)->assertSessionHasErrors('id');
    }

    public function test_the_bell_and_the_menu_point_to_this_screen(): void
    {
        $this->assertStringContainsString('Held studio wins', (string) __('games_utd::studio.alert_single_cap', [], 'en'));
        $this->assertStringContainsString('Held studio wins', (string) __('games_utd::studio.alert_studio_hour_cap', [], 'en'));
        $menu = json_decode((string) file_get_contents(base_path('Modules/GamesUtd/feature.json')), true)['slots']['panel_menu'][0]['children'];
        $this->assertContains(['title' => 'Held studio wins', 'uri' => 'game-studio-held', 'permission' => 'edit-games'], $menu);
    }

    // The full hold: the admin's button, who and when, and nothing else lifts it.

    public function test_the_screen_shows_the_full_hold_with_its_button_and_the_button_lifts_it_and_records_who_and_when(): void
    {
        \Modules\GamesUtd\Support\Wave\WaveSettings::putInFullHold('studio_hour_block');
        $admin = $this->admin();

        $html = $this->actingAs($admin, 'admin')->get('/admin/game-studio-held')->assertOk()->getContent();
        $this->assertStringContainsString('/admin/game-studio-held/lift', $html);

        $this->actingAs($admin, 'admin')->post('/admin/game-studio-held/lift')->assertRedirect();

        $state = \Modules\GamesUtd\Support\Wave\WaveSettings::fullHold();
        $this->assertSame([false, (int) $admin->id], [$state['on'], $state['lifted_by']]);
        $this->assertEqualsWithDelta(now()->getTimestamp(), $state['lifted_at'], 5);
        $after = $this->actingAs($admin, 'admin')->get('/admin/game-studio-held')->assertOk()->getContent();
        $this->assertStringNotContainsString('/admin/game-studio-held/lift', $after, 'no button when it is not on');
        $this->assertStringContainsString((string) $admin->name, $after, 'the page says who lifted it');
    }

    public function test_lifting_needs_the_permission_and_a_second_press_changes_nothing(): void
    {
        \Modules\GamesUtd\Support\Wave\WaveSettings::putInFullHold('studio_day_block');

        $this->actingAs($this->employeeWith(['browse-games']), 'admin')->post('/admin/game-studio-held/lift')->assertStatus(403);
        $this->assertTrue(\Modules\GamesUtd\Support\Wave\WaveSettings::fullHold()['on']);

        $first = $this->admin();
        $this->actingAs($first, 'admin')->post('/admin/game-studio-held/lift')->assertRedirect();
        $at = \Modules\GamesUtd\Support\Wave\WaveSettings::fullHold()['lifted_at'];
        $this->actingAs($this->admin(), 'admin')->post('/admin/game-studio-held/lift')->assertRedirect();

        $this->assertSame([$at, (int) $first->id], [\Modules\GamesUtd\Support\Wave\WaveSettings::fullHold()['lifted_at'], \Modules\GamesUtd\Support\Wave\WaveSettings::fullHold()['lifted_by']], 'the first lift stays on record');
    }

    public function test_the_player_can_see_his_own_held_wins_and_only_his(): void
    {
        $u = User::factory()->create();
        $other = User::factory()->create();
        $this->line($u, StudioFlow::HELD, 700, 0, 700);
        $this->line($u, StudioFlow::HELD, 900, 400, 500, 'studio_hour_cap');
        $this->line($u, StudioFlow::APPLIED, 555, 555, 0, null);
        $this->line($u, StudioFlow::RELEASED, 666, 0, 666);
        $this->line($other, StudioFlow::HELD, 123, 0, 123);

        $r = $this->withToken($u->createToken('session')->plainTextToken)->getJson('/api/games-utd/studios/held')->assertOk();

        $r->assertJsonPath('data.total', 1200);
        $this->assertCount(2, $r->json('data.wins'));
        $this->assertSame([500, 'limit'], [$r->json('data.wins.0.coins'), $r->json('data.wins.0.reason')], 'newest first, a word and no address or reason of the staff');
        $this->assertStringNotContainsString('203.0.113.9', $r->getContent());
    }

    public function test_the_full_hold_banner_says_that_lifting_does_not_pay_again_at_once(): void
    {
        \Modules\GamesUtd\Support\Wave\WaveSettings::putInFullHold('studio_hour_block');

        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/game-studio-held')->assertOk()->getContent();

        $key = 'Lifting it does not make the studio pay again at once: while the hour or the day is still full by the holding limits, new wins are still held.';
        $this->assertTrue(
            str_contains($html, e(__($key, [], 'en'))) || str_contains($html, e(__($key, [], 'ar'))),
            'the banner tells the admin what lifting does not do',
        );
    }

    public function test_the_total_the_player_sees_is_all_his_held_wins_not_only_the_newest_fifty(): void
    {
        $u = User::factory()->create();
        for ($i = 0; $i < 60; $i++) {
            $this->line($u, StudioFlow::HELD, 10, 0, 10);
        }

        $r = $this->withToken($u->createToken('session')->plainTextToken)->getJson('/api/games-utd/studios/held')->assertOk();

        $this->assertSame([600, 60, 50], [$r->json('data.total'), $r->json('data.count'), count($r->json('data.wins'))]);
    }

    public function test_a_request_with_no_token_at_all_gets_401_and_a_token_is_not_kept_for_the_next_request(): void
    {
        $this->getJson('/api/games-utd/studios/held')->assertStatus(401);

        $u = User::factory()->create();
        $this->withToken($u->createToken('session')->plainTextToken)->getJson('/api/games-utd/studios/held')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->getJson('/api/games-utd/studios/held')->assertStatus(401);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->getJson('/api/games-utd/studios/held')->assertStatus(401);
    }
}
