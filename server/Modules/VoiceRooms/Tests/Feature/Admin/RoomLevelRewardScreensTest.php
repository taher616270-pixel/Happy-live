<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use App\Support\Rewards\RewardPickers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Admin\Controllers\RoomLevelRewardController;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The screens of the room level rewards are the rooms' (moved from the levels): the intervals
 * (admin/room-level-intervals), the rewards of an interval (admin/room-level-interval-rewards/{interval_id}) and who won them
 * (admin/room-level-winners), on the rooms' tables and under the rooms' keys (voice_rooms.<verb>-level-intervals, voice_rooms.<verb>-level-rewards,
 * voice_rooms.browse-level-winners). An admin who had them in the levels keeps them.
 *
 * @group security
 */
final class RoomLevelRewardScreensTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const MIGRATION = 'Modules/VoiceRooms/Database/Migrations/2026_12_12_210000_give_the_room_level_reward_screens_to_who_had_them.php';

    private const INTERVALS = 'f_voice_rooms__level_intervals';

    private const REWARDS = 'f_voice_rooms__level_rewards';

    private const WINNERS = 'f_voice_rooms__level_winners';

    /** every rooms key of the three screens */
    private const KEYS = [
        'voice_rooms.browse-level-intervals', 'voice_rooms.show-level-intervals', 'voice_rooms.create-level-intervals', 'voice_rooms.edit-level-intervals', 'voice_rooms.delete-level-intervals',
        'voice_rooms.browse-level-rewards', 'voice_rooms.show-level-rewards', 'voice_rooms.create-level-rewards', 'voice_rooms.edit-level-rewards', 'voice_rooms.delete-level-rewards',
        'voice_rooms.browse-level-winners',
    ];

    private function permissionId(string $slug): int
    {
        return (int) (DB::table('admin_permissions')->where('slug', $slug)->value('id')
            ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]));
    }

    /** @return array{0: Admin, 1: int} the account and its role */
    private function adminWith(array $roleKeys, array $ownKeys = []): array
    {
        $tag = 'qa-rlr-' . uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($roleKeys as $slug) {
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $this->permissionId($slug), 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ($ownKeys as $slug) {
            DB::table('admin_user_permissions')->insert(['user_id' => $adminId, 'permission_id' => $this->permissionId($slug), 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return [Admin::findOrFail($adminId), (int) $roleId];
    }

    private function as(Admin $admin)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
    }

    private function migrate(): void
    {
        (require base_path(self::MIGRATION))->up();
        Admin::flushAllCachedPermissions();
    }

    private function interval(string $name = 'rooms 5-10', int $min = 5, int $max = 10): int
    {
        return (int) DB::table(self::INTERVALS)->insertGetId(['name' => $name, 'min' => $min, 'max' => $max, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, int> table => rows */
    private function grants(): array
    {
        return [
            'admin_permissions' => DB::table('admin_permissions')->count(),
            'admin_role_permissions' => DB::table('admin_role_permissions')->count(),
            'admin_user_permissions' => DB::table('admin_user_permissions')->count(),
        ];
    }

    public function test_an_admin_who_had_the_levels_screens_has_the_rooms_screens_after_the_migration(): void
    {
        [$admin, $role] = $this->adminWith(['browse-level-interval', 'create-reward-level-interval', 'browse-room-level-history'], ['edit-level-interval']);
        $this->as($admin)->get('/admin/room-level-intervals')->assertForbidden();

        $this->migrate();

        $held = fn (string $table, string $holder, int $id) => DB::table($table . ' as g')->join('admin_permissions as p', 'p.id', '=', 'g.permission_id')
            ->where('g.' . $holder, $id)->pluck('p.slug')->all();
        $this->assertEqualsCanonicalizing(
            ['browse-level-interval', 'create-reward-level-interval', 'browse-room-level-history', 'voice_rooms.browse-level-intervals', 'voice_rooms.create-level-rewards', 'voice_rooms.browse-level-winners'],
            $held('admin_role_permissions', 'role_id', $role),
            'the role keeps the levels keys and has the rooms key of the same screen and verb, and nothing more'
        );
        $this->assertEqualsCanonicalizing(['edit-level-interval', 'voice_rooms.edit-level-intervals'], $held('admin_user_permissions', 'user_id', (int) $admin->id), 'a key given to the account itself too');

        $this->as($admin)->get('/admin/room-level-intervals')->assertOk();
        $this->as($admin)->get('/admin/room-level-winners')->assertOk();
    }

    public function test_a_second_run_gives_nothing_more(): void
    {
        $this->adminWith(['browse-level-interval', 'delete-reward-level-interval', 'browse-room-level-history'], ['show-level-interval']);
        $this->migrate();
        $after = $this->grants();

        $this->migrate();

        $this->assertSame($after, $this->grants());
        foreach (self::KEYS as $key) {
            $this->assertLessThanOrEqual(1, DB::table('admin_permissions')->where('slug', $key)->count(), "one row of {$key}");
        }
    }

    public function test_the_levels_keys_their_grants_and_tables_are_not_touched(): void
    {
        [, $role] = $this->adminWith(['browse-level-interval', 'edit-reward-level-interval']);
        $old = DB::table('admin_permissions')->whereIn('slug', ['browse-level-interval', 'edit-reward-level-interval'])->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        $oldGrants = DB::table('admin_role_permissions')->where('role_id', $role)->orderBy('permission_id')->pluck('permission_id')->all();

        $this->migrate();

        $this->assertSame($old, DB::table('admin_permissions')->whereIn('slug', ['browse-level-interval', 'edit-reward-level-interval'])->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        $this->assertSame(2, DB::table('admin_role_permissions')->where('role_id', $role)->whereIn('permission_id', $oldGrants)->count());
        // the migration names no levels table and takes nothing away
        $source = (string) file_get_contents(base_path(self::MIGRATION));
        foreach (['level_intervals', 'reward_level_intervals', 'winner_level_intervals'] as $levelsTable) {
            $this->assertStringNotContainsString("'" . $levelsTable . "'", $source);
        }
        $this->assertStringNotContainsString('->delete(', $source);
        $this->assertStringNotContainsString('->update(', $source);
    }

    public function test_an_admin_without_the_rooms_keys_is_refused_and_nothing_is_written(): void
    {
        // a writer of other screens (not a read-only account, which the panel refuses every write anyway) who holds only the levels' key
        [$stranger] = $this->adminWith(['browse-rooms', 'edit-rooms', 'browse-level-interval']);
        $interval = $this->interval();
        $reward = (int) DB::table(self::REWARDS)->insertGetId(['interval_id' => $interval, 'type' => 'coins', 'target' => '25', 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->as($stranger)->get('/admin/room-level-intervals')->assertForbidden();
        $this->as($stranger)->get('/admin/room-level-intervals/create')->assertForbidden();
        $this->as($stranger)->get("/admin/room-level-interval-rewards/{$interval}")->assertForbidden();
        $this->as($stranger)->get('/admin/room-level-winners')->assertForbidden();
        $this->as($stranger)->get("/admin/room-level-winners-rewards/1/{$interval}")->assertForbidden();
        $this->as($stranger)->post('/admin/room-level-intervals', ['name' => 'x', 'min' => 1, 'max' => 2])->assertForbidden();
        $this->as($stranger)->post("/admin/room-level-interval-rewards/{$interval}", ['interval_id' => $interval, 'type' => 'coins', 'target3' => 999])->assertForbidden();
        $this->as($stranger)->put("/admin/room-level-interval-rewards/{$interval}/{$reward}", ['type' => 'coins', 'target3' => 999])->assertForbidden();
        $this->as($stranger)->delete("/admin/room-level-interval-rewards/{$interval}/{$reward}")->assertForbidden();
        $this->as($stranger)->delete("/admin/room-level-intervals/{$interval}")->assertForbidden();

        $this->assertSame(1, DB::table(self::INTERVALS)->count());
        $this->assertSame([['coins', '25']], DB::table(self::REWARDS)->get(['type', 'target'])->map(fn ($r) => [$r->type, (string) $r->target])->all());
    }

    public function test_who_may_only_browse_the_rewards_cannot_change_an_amount(): void
    {
        // a writer of another screen (a read-only account is refused every write by the panel before the screen is asked)
        [$reader] = $this->adminWith(['voice_rooms.browse-level-rewards', 'voice_rooms.browse-level-intervals', 'edit-rooms']);
        $interval = $this->interval();
        $reward = (int) DB::table(self::REWARDS)->insertGetId(['interval_id' => $interval, 'type' => 'coins', 'target' => '25', 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->as($reader)->get("/admin/room-level-interval-rewards/{$interval}")->assertOk();
        $this->as($reader)->put("/admin/room-level-interval-rewards/{$interval}/{$reward}", ['type' => 'coins', 'target3' => 999])->assertForbidden();
        $this->as($reader)->post("/admin/room-level-interval-rewards/{$interval}", ['interval_id' => $interval, 'type' => 'coins', 'target3' => 999])->assertForbidden();

        $this->assertSame('25', (string) DB::table(self::REWARDS)->where('id', $reward)->value('target'));
        $this->assertSame(1, DB::table(self::REWARDS)->count());
    }

    public function test_the_intervals_screen_reads_and_writes_the_rooms_table(): void
    {
        DB::table(self::REWARDS)->delete();
        DB::table(self::INTERVALS)->delete();
        [$admin] = $this->adminWith(['voice_rooms.browse-level-intervals', 'voice_rooms.create-level-intervals', 'voice_rooms.edit-level-intervals', 'voice_rooms.delete-level-intervals', 'voice_rooms.browse-level-rewards']);

        $this->assertLessThan(400, $this->as($admin)->post('/admin/room-level-intervals', ['name' => 'zz-rooms-11-20', 'min' => 11, 'max' => 20])->getStatusCode());
        $row = DB::table(self::INTERVALS)->where('name', 'zz-rooms-11-20')->first();
        $this->assertNotNull($row, 'the interval is the rooms\'');
        $this->assertSame([11, 20], [(int) $row->min, (int) $row->max]);

        $page = $this->as($admin)->get('/admin/room-level-intervals');
        $page->assertOk();
        $this->assertStringContainsString('zz-rooms-11-20', $page->getContent());
        $this->assertStringContainsString('room-level-interval-rewards/' . $row->id, $page->getContent(), 'the Gifts button opens its rewards');

        $this->assertLessThan(400, $this->as($admin)->put("/admin/room-level-intervals/{$row->id}", ['name' => 'zz-rooms-11-30', 'min' => 11, 'max' => 30])->getStatusCode());
        $this->assertSame(30, (int) DB::table(self::INTERVALS)->where('id', $row->id)->value('max'));

        $this->assertLessThan(400, $this->as($admin)->delete("/admin/room-level-intervals/{$row->id}")->getStatusCode());
        $this->assertSame(0, DB::table(self::INTERVALS)->where('id', $row->id)->count());
    }

    public function test_the_rewards_screen_writes_the_coin_amount_to_the_rooms_table(): void
    {
        $interval = $this->interval();
        [$admin] = $this->adminWith(['voice_rooms.browse-level-rewards', 'voice_rooms.create-level-rewards', 'voice_rooms.edit-level-rewards', 'voice_rooms.delete-level-rewards']);

        $this->assertLessThan(400, $this->as($admin)->post("/admin/room-level-interval-rewards/{$interval}", ['interval_id' => $interval, 'type' => 'coins', 'target3' => '25'])->getStatusCode());
        $reward = DB::table(self::REWARDS)->where('interval_id', $interval)->first();
        $this->assertNotNull($reward, 'the reward is the rooms\'');
        $this->assertSame(['coins', '25', 0], [$reward->type, (string) $reward->target, (int) $reward->expire], 'the 25 coins the owner will be paid; coins never expire');

        $page = $this->as($admin)->get("/admin/room-level-interval-rewards/{$interval}");
        $page->assertOk();
        $this->assertStringContainsString('25', $page->getContent());

        $this->assertLessThan(400, $this->as($admin)->put("/admin/room-level-interval-rewards/{$interval}/{$reward->id}", ['type' => 'coins', 'target3' => '40'])->getStatusCode());
        $this->assertSame('40', (string) DB::table(self::REWARDS)->where('id', $reward->id)->value('target'));

        $this->assertLessThan(400, $this->as($admin)->delete("/admin/room-level-interval-rewards/{$interval}/{$reward->id}")->getStatusCode());
        $this->assertSame(0, DB::table(self::REWARDS)->where('id', $reward->id)->count());
    }

    public function test_the_reward_form_is_one_of_the_screens_the_prize_pickers_are_offered_to(): void
    {
        $this->assertArrayHasKey('room-level-rewards', \App\Admin\Support\PanelSlots::all('reward.screen'));
    }

    /** every picker the form draws answers the admin who opens it: a picker whose owner does not know the screen is refused with a 403 */
    #[\PHPUnit\Framework\Attributes\Group('needs:Mall')]
    #[\PHPUnit\Framework\Attributes\Group('needs:Vip')]
    public function test_the_prize_pickers_of_the_reward_form_open(): void
    {
        [$super] = $this->adminWith([]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $super->id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $super = Admin::findOrFail($super->id);
        [$stranger] = $this->adminWith(['browse-rooms', 'edit-rooms']);

        $pickers = app(RewardPickers::class)->all();
        $this->assertArrayHasKey('ware', $pickers);
        $this->assertArrayHasKey('vip', $pickers);
        foreach (['ware', 'vip'] as $type) {
            $listed = \App\Admin\Support\HandleActionPolicy::selectables()[$pickers[$type]['selectable']] ?? [];
            $this->assertContains('room-level-rewards', $listed, "the {$type} picker is offered to the reward form");
            $url = '/admin/_handle_selectable_?selectable=' . str_replace(chr(92), '_', $pickers[$type]['selectable']);
            $this->as($super)->get($url)->assertOk();
            $this->as($stranger)->get($url)->assertForbidden();
        }
    }

    /** The duration field belongs to the kinds that have one: a server with none of them (no store, no VIP, no medals) gets no branch for it, not a branch with an empty list. */
    public function test_the_duration_is_offered_only_when_a_kind_of_prize_has_one(): void
    {
        $lists = function (): array {
            $form = (new \ReflectionMethod(RoomLevelRewardController::class, 'form'))->invoke(new RoomLevelRewardController());
            $type = $form->fields()->first(fn ($field) => $field->column() === 'type');

            return array_values(array_map(fn (array $one) => $one['value'], array_filter(
                (new \ReflectionProperty($type, 'conditions'))->getValue($type), fn (array $one) => $one['operator'] === 'in'
            )));
        };
        $pickers = new \ReflectionProperty(RewardPickers::class, 'pickers');
        $before = $pickers->getValue();
        app()->instance(RewardPickers::class, new RewardPickers());   // an owner (the VIP) registers its kind again each time the container builds one: the form must be handed this one
        try {
            RewardPickers::flush();
            $none = $lists();
            app(RewardPickers::class)->register('ware', 'ware', \App\Selectables\AllUsers::class, 'target1');
            $ware = $lists();
        } finally {
            app()->forgetInstance(RewardPickers::class);
            $pickers->setValue(null, $before);
        }

        $this->assertSame([], $none, 'no kind of prize has a duration: no branch');
        $this->assertSame([['ware']], $ware, 'the store alone: its duration is offered');
    }

    /** money: the coins a reward pays are a whole number, at least one; nothing else is written, on a new reward or on an edit */
    public function test_a_coin_amount_that_is_not_a_whole_number_above_zero_is_refused_and_nothing_is_written(): void
    {
        $interval = $this->interval();
        [$admin] = $this->adminWith(['voice_rooms.browse-level-rewards', 'voice_rooms.create-level-rewards', 'voice_rooms.edit-level-rewards']);

        foreach (['-5', '0', '2.5', '-0.5', 'abc', '1e3', ''] as $coins) {
            $this->as($admin)->post("/admin/room-level-interval-rewards/{$interval}", ['interval_id' => $interval, 'type' => 'coins', 'target3' => $coins]);
            $this->assertSame(0, DB::table(self::REWARDS)->where('interval_id', $interval)->count(), "a new reward of {$coins} coins is refused");
        }

        $reward = (int) DB::table(self::REWARDS)->insertGetId(['interval_id' => $interval, 'type' => 'coins', 'target' => '25', 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['-5', '0', '2.5'] as $coins) {
            $this->as($admin)->put("/admin/room-level-interval-rewards/{$interval}/{$reward}", ['type' => 'coins', 'target3' => $coins]);
            $this->as($admin)->put("/admin/room-level-interval-rewards/{$interval}/{$reward}", ['target3' => $coins]);   // the type not posted: the reward's own
            $this->assertSame('25', (string) DB::table(self::REWARDS)->where('id', $reward)->value('target'), "an edit to {$coins} coins is refused");
        }
    }

    public function test_the_winners_screen_lists_the_rooms_winners_and_what_each_was_given(): void
    {
        $interval = $this->interval();
        $reward = (int) DB::table(self::REWARDS)->insertGetId(['interval_id' => $interval, 'type' => 'coins', 'target' => '77', 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $owner = User::factory()->create(['name' => 'zz-room-level-winner']);
        DB::table(self::WINNERS)->insert(['user_id' => $owner->id, 'reward_id' => $reward, 'user_level' => 6, 'min' => 5, 'max' => 10, 'type' => 'coins', 'interval_id' => $interval, 'created_at' => now(), 'updated_at' => now()]);
        [$admin] = $this->adminWith(['voice_rooms.browse-level-winners']);

        $page = $this->as($admin)->get('/admin/room-level-winners');
        $page->assertOk();
        $this->assertStringContainsString('zz-room-level-winner', $page->getContent());
        $this->assertStringContainsString("room-level-winners-rewards/{$owner->id}/{$interval}", $page->getContent());

        $given = $this->as($admin)->get("/admin/room-level-winners-rewards/{$owner->id}/{$interval}");
        $given->assertOk();
        $this->assertStringContainsString('77', $given->getContent());
    }

    public function test_a_winner_whose_reward_is_gone_is_still_listed(): void
    {
        $interval = $this->interval();
        $owner = User::factory()->create(['name' => 'zz-room-level-orphan']);
        DB::table(self::WINNERS)->insert(['user_id' => $owner->id, 'reward_id' => null, 'user_level' => 7, 'min' => 5, 'max' => 10, 'type' => 'coins', 'interval_id' => $interval, 'created_at' => now(), 'updated_at' => now()]);
        [$admin] = $this->adminWith(['voice_rooms.browse-level-winners']);

        $this->as($admin)->get('/admin/room-level-winners')->assertOk();
        $this->as($admin)->get("/admin/room-level-winners-rewards/{$owner->id}/{$interval}")->assertOk();
    }

    /**
     * The row's delete button of the grid (Grid\Actions\Delete) is the base's generic delete, which reads "delete-<name>" only: with the
     * rooms' voice_rooms. key it is drawn for, and works for, a platform admin alone (accepted for now; the base's fix is asked for 1.1.5).
     * An admin who holds voice_rooms.delete-level-intervals does not see it, and the generic delete leaves his row alone.
     */
    public function test_the_row_delete_button_is_the_platform_admins_only(): void
    {
        $interval = $this->interval('zz-rooms-delete-me');
        [$admin] = $this->adminWith(['voice_rooms.browse-level-intervals', 'voice_rooms.edit-level-intervals', 'voice_rooms.delete-level-intervals']);
        [$super] = $this->adminWith(['voice_rooms.browse-level-intervals']);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $super->id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $super = Admin::findOrFail($super->id);
        $this->assertFalse($admin->isPlatformAdmin());
        $this->assertTrue($super->isPlatformAdmin());

        $label = (string) __('admin.delete');
        $forSuper = substr_count((string) $this->as($super)->get('/admin/room-level-intervals')->assertOk()->getContent(), $label);
        $forAdmin = substr_count((string) $this->as($admin)->get('/admin/room-level-intervals')->assertOk()->getContent(), $label);
        $this->assertGreaterThan($forAdmin, $forSuper, 'the delete button is drawn for the platform admin, not for the admin who holds the rooms key');

        $press = fn (Admin $who) => $this->as($who)->post('/admin/_handle_action_', [
            '_action' => str_replace(chr(92), '_', \Encore\Admin\Grid\Actions\Delete::class),
            '_model' => str_replace(chr(92), '_', \Modules\VoiceRooms\Entities\RoomLevelRewardInterval::class),
            '_key' => $interval,
        ]);

        $press($admin);
        $this->assertSame(1, DB::table(self::INTERVALS)->where('id', $interval)->count(), 'the generic delete leaves the row of an admin who is not a platform admin');

        $press($super)->assertOk();
        $this->assertSame(0, DB::table(self::INTERVALS)->where('id', $interval)->count(), 'the platform admin deletes it');
    }

    public function test_the_feature_declares_the_screens_menu_and_keys(): void
    {
        $feature = json_decode((string) file_get_contents(base_path('Modules/VoiceRooms/feature.json')), true);

        foreach (self::KEYS as $key) {
            $this->assertContains($key, array_column($feature['slots']['panel_permissions'], 'key'));
        }
        $menu = array_column($feature['slots']['panel_menu'][0]['children'], 'permission', 'uri');
        $this->assertSame('voice_rooms.browse-level-intervals', $menu['room-level-intervals'] ?? null);
        $this->assertSame('voice_rooms.browse-level-winners', $menu['room-level-winners'] ?? null);
        $screen = collect($feature['slots']['panel_screens'])->firstWhere('id', 'admin-room-level-rewards');
        $this->assertSame('room-level-intervals', $screen['path'] ?? null);
        $this->assertSame(['room-level-interval-rewards', 'room-level-winners', 'room-level-winners-rewards'], $screen['guard_paths'] ?? null);
    }
}
