<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Levels\Services\ExpGrants;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * «Grant level points»: the one way a panel user gives exp. Points only, through the exp writer; the level is worked out from the points (and the
 * points from a wanted level), never written. Its own permission (no user id is special), a reason, one grant per form token, a log.
 */
final class LevelGrantPageTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->updateOrInsert(['slug' => 'levels'], ['name' => 'levels', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_levels');
        DB::table('level_tiers')->whereIn('type', [1, 2])->delete();
        foreach ([1, 2] as $type) {
            foreach ([1 => 100, 2 => 250, 3 => 1000] as $level => $exp) {
                DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => "{$type}-{$level}.png"]);
            }
        }
        \Modules\Levels\Entities\LevelTier::flushLevelCaches();
    }

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_levels');
        parent::tearDown();
    }

    private function adminWith(array $permissions, ?int $id = null, string $type = 'employee'): Admin
    {
        $tag = 'lv-grant-' . uniqid();
        $row = ['email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => $type, 'created_at' => now(), 'updated_at' => now()];
        $id = $id === null ? DB::table('admin_users')->insertGetId($row) : (DB::table('admin_users')->insert($row + ['id' => $id]) ? $id : $id);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::findOrFail($id);
    }

    private function send(Admin $admin, string $uri, array $data)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post($uri, $data + ['_token' => csrf_token()]);
    }

    private function grant(Admin $admin, User $user, array $over = [])
    {
        return $this->send($admin, '/admin/level-grants', $over + ['user_id' => $user->id, 'user_id_uid' => \App\Support\Identity\UserNumber::of($user), 'ladder' => 'wealth', 'amount' => 300, 'reason' => 'compensation', 'grant_token' => (string) Str::uuid()]);
    }

    private function exp(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('total_diamond_send');
    }

    private function user(int $exp = 0): User
    {
        return User::factory()->create(['total_diamond_send' => $exp, 'sender_level' => 0]);
    }

    public function test_points_give_the_level_they_lead_to(): void
    {
        $user = $this->user(50);
        $r = app(ExpGrants::class)->levelAfterPoints($user, 'wealth', 200);

        $this->assertSame(0, $r['level']);
        $this->assertSame(2, $r['level_after'], '50 + 200 = 250 is level 2');
    }

    public function test_a_wanted_level_gives_the_points_it_needs(): void
    {
        $user = $this->user(50);
        $grants = app(ExpGrants::class);

        $r = $grants->pointsForLevel($user, 'wealth', 3);
        $this->assertSame(['ok', 950, 3], [$r['status'], $r['points'], $r['level_after']], 'level 3 starts at 1000, the user has 50');

        $r = $grants->pointsForLevel($user, 'wealth', 2);
        $this->assertSame(200, $r['points']);
    }

    public function test_a_level_not_above_the_current_one_is_not_a_grant(): void
    {
        $user = $this->user(300);
        $r = app(ExpGrants::class)->pointsForLevel($user, 'wealth', 2);

        $this->assertSame('not_higher', $r['status']);
        $this->assertSame(0, $r['points']);
        $this->assertSame('not_higher', app(ExpGrants::class)->pointsForLevel($user, 'wealth', 1)['status']);
    }

    public function test_a_level_above_the_last_one_stops_at_the_last_one(): void
    {
        $user = $this->user(0);
        $r = app(ExpGrants::class)->pointsForLevel($user, 'wealth', 99);

        $this->assertSame('capped', $r['status']);
        $this->assertSame(3, $r['target_level']);
        $this->assertSame(1000, $r['points']);
    }

    public function test_the_preview_answers_in_both_directions_for_the_permitted(): void
    {
        $admin = $this->adminWith([\Modules\Levels\Admin\Controllers\LevelGrantController::PERMISSION]);
        $user = $this->user(0);

        $byPoints = $this->send($admin, '/admin/level-grants/preview', ['user_id' => $user->id, 'user_id_uid' => $this->uidOf($user), 'ladder' => 'wealth', 'from' => 'points', 'value' => 250]);
        $byPoints->assertOk();
        $this->assertSame(2, $byPoints->json('level_after'));

        $byLevel = $this->send($admin, '/admin/level-grants/preview', ['user_id' => $user->id, 'user_id_uid' => $this->uidOf($user), 'ladder' => 'wealth', 'from' => 'level', 'value' => 2]);
        $this->assertSame(250, $byLevel->json('points'));
        $this->assertSame(['ok', true], [$byLevel->json('status'), $byLevel->json('ok')], 'the page reads ok and status');

        $lowUser = $this->user(300);
        $lowAnswer = $this->send($admin, '/admin/level-grants/preview', ['user_id' => $lowUser->id, 'user_id_uid' => $this->uidOf($lowUser), 'ladder' => 'wealth', 'from' => 'level', 'value' => 1]);
        $this->assertSame('not_higher', $lowAnswer->json('status'));
    }

    public function test_without_the_permission_nothing_works_whatever_the_admin_id_is(): void
    {
        foreach ([null, 1, 2] as $id) {
            if ($id !== null && DB::table('admin_users')->where('id', $id)->exists()) {
                continue;
            }
            $admin = $this->adminWith([], $id);
            $user = $this->user(0);

            $this->grant($admin, $user)->assertForbidden();
            $this->send($admin, '/admin/level-grants/preview', ['user_id' => $user->id, 'ladder' => 'wealth', 'from' => 'points', 'value' => 5])->assertForbidden();
            $this->assertSame(0, $this->exp($user), 'admin id ' . var_export($id, true));
            $this->assertSame(0, DB::table('f_levels__exp_grants')->where('user_id', $user->id)->count());
        }
    }

    public function test_the_old_level_switch_permission_does_not_open_it(): void
    {
        $user = $this->user(0);
        $this->grant($this->adminWith(['level-switch-users']), $user)->assertForbidden();
        $this->assertSame(0, $this->exp($user));
    }

    public function test_a_grant_adds_points_moves_the_level_and_is_logged(): void
    {
        $admin = $this->adminWith([\Modules\Levels\Admin\Controllers\LevelGrantController::PERMISSION]);
        $user = $this->user(0);

        $this->grant($admin, $user, ['amount' => 300, 'reason' => 'event prize'])->assertRedirect();

        $this->assertSame(300, $this->exp($user));
        $this->assertSame(2, (int) DB::table('users')->where('id', $user->id)->value('sender_level'));
        $log = DB::table('f_levels__exp_grants')->where('user_id', $user->id)->first();
        $this->assertSame([$admin->id, 300, 0, 2, 'event prize', 'wealth'], [(int) $log->admin_id, (int) $log->points, (int) $log->level_before, (int) $log->level_after, $log->reason, $log->ladder]);
    }

    public function test_the_reason_is_required(): void
    {
        $admin = $this->adminWith([\Modules\Levels\Admin\Controllers\LevelGrantController::PERMISSION]);
        $user = $this->user(0);

        foreach ([null, '', '  '] as $reason) {
            $this->grant($admin, $user, ['reason' => $reason])->assertStatus(422);
        }
        $this->assertSame(0, $this->exp($user));
    }

    public function test_an_id_posted_by_hand_without_its_uid_is_refused(): void
    {
        $admin = $this->adminWith([\Modules\Levels\Admin\Controllers\LevelGrantController::PERMISSION]);
        $user = $this->user(0);
        $other = $this->user(0);

        $this->grant($admin, $user, ['user_id_uid' => ''])->assertStatus(422);
        $this->grant($admin, $user, ['user_id_uid' => \App\Support\Identity\UserNumber::of($other)])->assertStatus(422);
        $this->assertSame([0, 0], [$this->exp($user), $this->exp($other)]);
    }

    private function uidOf(User $user): string
    {
        return \App\Support\Identity\UserNumber::of($user);
    }

    /** an account bound to one area (the column `gender` stands in for the area: the scope names it), as the user picker's own test does */
    private function bindToArea(Admin $admin, int $area, ?string $column = 'gender'): void
    {
        \Illuminate\Support\Facades\Auth::shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->login($admin);
        $scope = \Mockery::mock(\App\Contracts\AdminRecordScope::class)->shouldIgnoreMissing();
        $scope->shouldReceive('areaBoundKinds')->andReturn(['none']);
        $scope->shouldReceive('scopedIds')->andReturn([$area]);
        $scope->shouldReceive('ownAreaIds')->andReturn([$area]);
        $scope->shouldReceive('territoryColumn')->andReturn($column);
        $this->app->instance(\App\Contracts\AdminRecordScope::class, $scope);
    }

    public function test_the_preview_of_an_account_bound_to_an_area_shows_nobody_outside_it(): void
    {
        $admin = $this->adminWith([\Modules\Levels\Admin\Controllers\LevelGrantController::PERMISSION], null, 'employee');
        $near = User::factory()->create(['gender' => 1, 'name' => 'Near Person', 'total_diamond_send' => 111]);
        $far = User::factory()->create(['gender' => 2, 'name' => 'Far Person', 'total_diamond_send' => 222]);
        $this->bindToArea($admin, 1);
        $body = fn (User $u) => ['user_id' => $u->id, 'user_id_uid' => $this->uidOf($u), 'ladder' => 'wealth', 'from' => 'points', 'value' => 5];

        $ok = $this->send($admin, '/admin/level-grants/preview', $body($near));
        $this->assertSame(200, $ok->getStatusCode());
        $this->assertSame('Near Person', $ok->json('name'));

        $refused = $this->send($admin, '/admin/level-grants/preview', $body($far));
        $this->assertSame(422, $refused->getStatusCode(), 'a user of another area was answered');
        $this->assertStringNotContainsString('Far Person', $refused->getContent());
        $this->assertStringNotContainsString('222', $refused->getContent());

        $this->assertSame(422, $this->send($admin, '/admin/level-grants/preview', ['user_id_uid' => ''] + $body($near))->getStatusCode(), 'an id posted by hand without its UID is refused');
    }

    public function test_the_log_and_the_prefilled_user_of_an_account_bound_to_an_area_hide_other_areas(): void
    {
        $admin = $this->adminWith([\Modules\Levels\Admin\Controllers\LevelGrantController::PERMISSION], null, 'employee');
        $near = User::factory()->create(['gender' => 1, 'name' => 'Near Person']);
        $far = User::factory()->create(['gender' => 2, 'name' => 'Far Person']);
        foreach ([$near, $far] as $u) {
            DB::table('f_levels__exp_grants')->insert(['admin_id' => $admin->id, 'user_id' => $u->id, 'ladder' => 'wealth', 'points' => 7, 'level_before' => 0, 'level_after' => 0, 'reason' => 'seed', 'grant_token' => (string) Str::uuid(), 'created_at' => now()]);
        }
        $this->bindToArea($admin, 1);

        $html = $this->actingAs($admin, 'admin')->get('/admin/level-grants?user=' . $far->id)->assertOk()->getContent();

        $this->assertStringContainsString('Near Person', $html);
        $this->assertStringNotContainsString('Far Person', $html, 'the log or the picker showed a user of another area');
    }

    private function seedLogOf(Admin $admin, array $users): void
    {
        foreach ($users as $u) {
            DB::table('f_levels__exp_grants')->insert(['admin_id' => $admin->id, 'user_id' => $u->id, 'ladder' => 'wealth', 'points' => 7, 'level_before' => 0, 'level_after' => 0, 'reason' => 'seed', 'grant_token' => (string) Str::uuid(), 'created_at' => now()]);
        }
    }

    public function test_an_area_account_on_a_server_that_names_no_area_column_sees_an_empty_log(): void
    {
        $admin = $this->adminWith([\Modules\Levels\Admin\Controllers\LevelGrantController::PERMISSION]);
        $near = User::factory()->create(['gender' => 1, 'name' => 'Near Person']);
        $far = User::factory()->create(['gender' => 2, 'name' => 'Far Person']);
        $this->seedLogOf($admin, [$near, $far]);
        $this->bindToArea($admin, 1, null);   // bound to an area, but the scope names no column to tell whose area a user is in: fail closed

        $html = $this->actingAs($admin, 'admin')->get('/admin/level-grants')->assertOk()->getContent();

        $this->assertStringNotContainsString('Near Person', $html);
        $this->assertStringNotContainsString('Far Person', $html);
        $this->assertStringContainsString(e(__('No grants yet')), $html, 'the log is empty, not filtered by a column that does not exist');
    }

    public function test_an_account_bound_to_no_area_sees_the_whole_log(): void
    {
        $admin = $this->adminWith([\Modules\Levels\Admin\Controllers\LevelGrantController::PERMISSION]);
        $near = User::factory()->create(['gender' => 1, 'name' => 'Near Person']);
        $far = User::factory()->create(['gender' => 2, 'name' => 'Far Person']);
        $this->seedLogOf($admin, [$near, $far]);

        $html = $this->actingAs($admin, 'admin')->get('/admin/level-grants')->assertOk()->getContent();

        $this->assertStringContainsString('Near Person', $html);
        $this->assertStringContainsString('Far Person', $html);
    }

    public function test_the_two_ladders_have_their_own_numbers(): void
    {
        DB::table('level_tiers')->whereIn('type', [1, 2])->delete();
        foreach ([2 => [1 => 100, 2 => 250, 3 => 1000], 1 => [1 => 40, 2 => 60, 3 => 80, 4 => 90]] as $type => $rows) {
            foreach ($rows as $level => $exp) {
                DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => '']);
            }
        }
        \Modules\Levels\Entities\LevelTier::flushLevelCaches();
        $user = User::factory()->create(['total_diamond_send' => 0, 'total_diamond_received' => 0, 'sender_level' => 0, 'received_level' => 0]);
        $grants = app(ExpGrants::class);

        $this->assertSame(1, $grants->levelAfterPoints($user, 'wealth', 100)['level_after'], 'wealth: 100 is level 1');
        $this->assertSame(3, $grants->levelAfterPoints($user, 'charm', 80)['level_after'], 'charm: 80 is level 3');
        $this->assertSame(3, $grants->topLevel('wealth'));
        $this->assertSame(4, $grants->topLevel('charm'));
        $this->assertSame(1000, $grants->pointsForLevel($user, 'wealth', 3)['points']);
        $this->assertSame(80, $grants->pointsForLevel($user, 'charm', 3)['points']);

        $admin = $this->adminWith([\Modules\Levels\Admin\Controllers\LevelGrantController::PERMISSION]);
        $this->grant($admin, $user, ['ladder' => 'charm', 'amount' => 80])->assertRedirect();

        $row = DB::table('users')->where('id', $user->id)->first();
        $this->assertSame([3, 0], [(int) $row->received_level, (int) $row->sender_level], 'a charm grant moves the received level only');
        $this->assertSame(3, (int) DB::table('f_levels__exp_grants')->where('user_id', $user->id)->value('level_after'));
    }

    public function test_a_repeated_press_writes_no_second_log_row_and_answers_a_warning(): void
    {
        $admin = $this->adminWith([\Modules\Levels\Admin\Controllers\LevelGrantController::PERMISSION]);
        $user = $this->user(0);
        $token = (string) Str::uuid();

        $this->grant($admin, $user, ['grant_token' => $token])->assertRedirect();
        $again = $this->grant($admin, $user, ['grant_token' => $token]);

        $again->assertRedirect();
        $this->assertSame('warning', session('toastr')->first('type'), 'the second press says nothing was granted');
        $this->assertSame(1, DB::table('f_levels__exp_grants')->where('user_id', $user->id)->count());

        $service = app(ExpGrants::class)->grant((int) $admin->id, (int) $user->id, 'wealth', 300, 'again', $token);
        $this->assertSame(0, $service['given']);
        $this->assertSame(1, DB::table('f_levels__exp_grants')->where('user_id', $user->id)->count(), 'the service writes no row for a repeated token');
    }

    public function test_without_the_permission_the_preview_and_the_page_are_forbidden(): void
    {
        $admin = $this->adminWith([]);
        $user = $this->user(0);

        $this->send($admin, '/admin/level-grants/preview', ['user_id' => $user->id, 'user_id_uid' => $this->uidOf($user), 'ladder' => 'wealth', 'from' => 'points', 'value' => 5])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')->get('/admin/level-grants')->assertForbidden();
    }

    /** the road in front of the controller (the role middleware) may turn a stranger back first; the controller checks the grant itself too */
    public function test_each_action_of_the_controller_refuses_an_account_without_the_grant_by_itself(): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->adminWith([]), 'admin');
        $controller = app(\Modules\Levels\Admin\Controllers\LevelGrantController::class);
        $user = $this->user(0);
        $request = \Illuminate\Http\Request::create('/x', 'POST', ['user_id' => $user->id, 'user_id_uid' => $this->uidOf($user), 'ladder' => 'wealth', 'from' => 'points', 'value' => 5, 'amount' => 5, 'reason' => 'abcd', 'grant_token' => (string) Str::uuid()]);

        foreach (['preview' => [$request], 'grant' => [$request], 'page' => [$request, new \Encore\Admin\Layout\Content()]] as $action => $args) {
            try {
                $controller->{$action}(...$args);
                $this->fail("{$action} answered an account without the grant");
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode(), $action);
            }
        }
        $this->assertSame(0, $this->exp($user));
    }

    public function test_the_reason_must_have_three_characters(): void
    {
        $admin = $this->adminWith([\Modules\Levels\Admin\Controllers\LevelGrantController::PERMISSION]);
        $user = $this->user(0);

        $this->grant($admin, $user, ['reason' => 'ab'])->assertStatus(422);
        $this->assertSame(0, $this->exp($user));
        $this->grant($admin, $user, ['reason' => 'abc'])->assertRedirect();
        $this->assertSame(300, $this->exp($user));
    }

    public function test_a_double_click_with_the_same_token_grants_once(): void
    {
        $admin = $this->adminWith([\Modules\Levels\Admin\Controllers\LevelGrantController::PERMISSION]);
        $user = $this->user(0);
        $token = (string) Str::uuid();

        $this->grant($admin, $user, ['grant_token' => $token]);
        $this->grant($admin, $user, ['grant_token' => $token]);

        $this->assertSame(300, $this->exp($user));
        $this->assertSame(1, DB::table('f_levels__exp_grants')->where('user_id', $user->id)->count());

        $this->grant($admin, $user);
        $this->assertSame(600, $this->exp($user), 'a new render of the form is a new grant');
    }

    public function test_a_manual_grant_is_exact_whatever_the_sources_page_says(): void
    {
        DB::table('f_levels__exp_source_settings')->insert(['source' => 'levels.admin_wealth', 'enabled' => false, 'multiplier' => 5, 'daily_cap_per_user' => 1, 'updated_at' => now()]);
        $admin = $this->adminWith([\Modules\Levels\Admin\Controllers\LevelGrantController::PERMISSION]);
        $user = $this->user(0);

        $this->grant($admin, $user, ['amount' => 120]);

        $this->assertSame(120, $this->exp($user));
        $this->assertArrayNotHasKey('levels.admin_wealth', \Modules\Levels\Support\ExpSourceCatalog::adjustable());
    }

    public function test_there_is_no_way_left_to_set_a_level_directly(): void
    {
        $admin = $this->adminWith(['*']);
        $user = $this->user(0);

        foreach (['/admin/edit-level' => ['id' => $user->id, 'total_sender_level' => 50, 'total_received_level' => 50], '/admin/add-exp' => ['id' => $user->id, 'ladder' => 'wealth', 'amount' => 5, 'grant_token' => (string) Str::uuid()]] as $uri => $body) {
            $this->assertContains($this->send($admin, $uri, $body)->getStatusCode(), [404, 405], $uri);
        }
        $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('sender_level'));

        $form = file_get_contents(base_path('Modules/Levels/Admin/Support/LevelFormFields.php'));
        foreach (['total_sender_level', 'total_received_level', 'add_exp', '== 1', '== 2', 'loggedInUserId'] as $gone) {
            $this->assertStringNotContainsString($gone, $form, "the user form still carries {$gone}");
        }
        $this->assertFileDoesNotExist(base_path('Modules/Levels/Http/Controllers/web/UserLevelActionsController.php'));
    }
}
