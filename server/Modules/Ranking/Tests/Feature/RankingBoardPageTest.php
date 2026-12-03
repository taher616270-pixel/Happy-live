<?php

declare(strict_types=1);

namespace Modules\Ranking\Tests\Feature;

use App\Models\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Ranking\Http\Controllers\RankingBoardController;
use Modules\Ranking\Services\RankingService;
use Modules\Ranking\Tests\Support\CallsTheRankingApi;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Ranking > Ranking board: the app's boards on a panel page. The rows must be the API's rows (same class, period, order, names, levels, gaps), every
 * total is shown to the people who hold `ranking.board.view`, the number printed is the one people see (not users.id), and a person without the
 * permission gets 403.
 */
final class RankingBoardPageTest extends RegressionTestCase
{
    use CallsTheRankingApi;

    private const SCORES = [900000000, 5500000, 4200, 77];

    /** @return array<int, \App\Models\User> */
    private function boardUsers(): array
    {
        $users = [];
        foreach (self::SCORES as $i => $score) {
            $users[$i] = $this->makeUser(['name' => 'Board User ' . $i]);
        }
        $this->boardOf(array_combine(array_map(fn ($u) => $u->id, $users), self::SCORES));

        return $users;
    }

    private function admin(array $permissions = []): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-board-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $slug = 'board-' . uniqid();
        $role = $permissions === [] ? 'administrator' : $slug;
        $roleId = $permissions === [] ? $this->adminRoleId('administrator') : (int) DB::table('admin_roles')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $permission) {
            $pid = DB::table('admin_permissions')->where('slug', $permission)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $permission, 'slug' => $permission, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    public function test_the_rows_are_the_api_rows_for_every_board_and_period(): void
    {
        $users = $this->boardUsers();
        $this->signIn();

        foreach ([1 => 'receiver', 2 => 'sender', 4 => 'user', 6 => 'user'] as $class => $_) {
            foreach ([0, 1, 2, 3] as $type) {
                $api = $this->postJson($this->rankingUrl(), ['class' => $class, 'type' => $type, 'is_home' => 0])->assertOk()->json('data');
                $apiRows = array_values(array_filter(array_merge($api['top'], $api['other']), fn ($r) => ($r['user_id'] ?? 0) > 0));
                $panel = app(RankingService::class)->panelBoard($class, $type, 10);

                $this->assertCount(count(self::SCORES), $panel, "class {$class} type {$type}");
                $this->assertSame(array_column($apiRows, 'user_id'), array_column($panel, 'user_id'), "same people in the same order: class {$class} type {$type}");
                foreach ($apiRows as $i => $row) {
                    foreach (['rank', 'name', 'avatar', 'gap_to_above', 'gap_to_above_text', 'vip_level', 'sender_level', 'receiver_level', 'achievement_images'] as $key) {
                        $this->assertSame($row[$key] ?? null, $panel[$i][$key] ?? null, "{$key} of row {$i}: class {$class} type {$type}");
                    }
                }
                // the panel carries every total, the API only the reader's own
                $this->assertSame(self::SCORES, array_column($panel, 'score'), "class {$class} type {$type}");
                $this->assertSame(array_map('numToString', self::SCORES), array_column($panel, 'score_text'));
            }
        }
        $this->assertSame($users[0]->id, app(RankingService::class)->panelBoard(2, 1, 10)[0]['user_id']);
    }

    public function test_the_limit_cuts_the_board_like_the_apis(): void
    {
        $this->boardUsers();

        $this->assertCount(2, app(RankingService::class)->panelBoard(2, 1, 2));
    }

    public function test_the_page_prints_the_public_number_names_full_and_short_totals_and_the_gap(): void
    {
        $users = $this->boardUsers();
        DB::table('users')->where('id', $users[0]->id)->update(['uid' => '7777']);

        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/ranking-board?class=2&type=1')->assertOk()->getContent();

        $this->assertStringContainsString('Board User 0', $html);
        $this->assertStringContainsString('>7777<', $html, 'the public number, not users.id');
        $this->assertStringContainsString('900,000,000', $html);
        $this->assertStringContainsString(numToString(900000000), $html);
        $this->assertStringContainsString('data-ranking-rows="4"', $html);
        $this->assertStringContainsString(number_format(900000000 - 5500000 + 1), $html, 'the gap to the row above');
    }

    public function test_the_tabs_are_the_apps_boards_and_periods_in_arabic_and_no_country_filter(): void
    {
        $this->boardUsers();

        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/ranking-board?locale=ar')->assertOk()->getContent();

        foreach (['الثراء', 'الجاذبية', 'الألعاب', 'هدايا الحظ', 'كل ساعة', 'يومي', 'أسبوعي', 'شهري'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsStringIgnoringCase('israel', $html);
        $this->assertStringNotContainsString('إسرائيل', $html);
    }

    public function test_an_unknown_board_or_period_falls_back_to_the_default_instead_of_failing(): void
    {
        $this->boardUsers();

        $this->actingAs($this->admin(), 'admin')->get('/admin/ranking-board?class=99&type=9&limit=100000')->assertOk();
    }

    public function test_a_holder_of_the_permission_sees_the_page(): void
    {
        $this->boardUsers();

        $this->actingAs($this->admin(['ranking.board.view']), 'admin')->get('/admin/ranking-board')->assertOk();
    }

    /** the controller itself: the denied page of the panel ends the process inside a request, which a test cannot survive */
    public function test_a_person_without_the_permission_gets_403(): void
    {
        $this->boardUsers();
        foreach ([['edit-settings'], ['ranking.frames.manage']] as $others) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($this->admin($others), 'admin');
            try {
                app(RankingBoardController::class)->index(Request::create('/admin/ranking-board'), app(Content::class), app(RankingService::class));
                $this->fail('the page let a person without ranking.board.view through');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    public function test_the_page_declares_its_menu_row_and_permission(): void
    {
        $manifest = json_decode((string) file_get_contents(module_path('Ranking', 'feature.json')), true);
        $children = $manifest['slots']['panel_menu'][0]['children'];
        $this->assertContains(['title' => 'Ranking board', 'uri' => 'ranking-board', 'permission' => 'ranking.board.view'], $children);
        $this->assertContains('ranking.board.view', array_column($manifest['slots']['panel_permissions'], 'key'));
    }
}
