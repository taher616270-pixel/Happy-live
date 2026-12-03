<?php

namespace Tests\Feature\Admin;

use App\Admin\Rules\PanelUser;
use App\Admin\Support\PanelUserLookup;
use App\Models\Admin;
use App\Models\User;
use App\Support\Identity\UserNumber;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** <x-panel.user-picker>: the admin types a UID, the server stores users.id, and an id that did not come from a UID is refused. */
class PanelUserPickerTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function uidOf(User $user): string
    {
        return UserNumber::of($user);
    }

    private function check(array $data): bool
    {
        return ! Validator::make($data, ['owner_id' => ['required', new PanelUser()]])->fails();
    }

    private function signInAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-pick-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId(['name' => 'All ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $this->adminRoleId('administrator'), 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
    }

    public function test_a_typed_uid_becomes_the_users_id(): void
    {
        $user = User::factory()->create();

        $this->assertSame($user->id, PanelUserLookup::find($this->uidOf($user))?->id);
        $this->assertSame($user->id, PanelUserLookup::find(' ' . $this->uidOf($user) . ' ')?->id, 'spaces around the typed number are ignored');
        $this->assertTrue($this->check(['owner_id' => (string) $user->id, 'owner_id_uid' => $this->uidOf($user)]));
    }

    public function test_a_uid_nobody_has_is_refused(): void
    {
        $this->assertNull(PanelUserLookup::find('987654321098765'));
        $this->assertNull(PanelUserLookup::find(''));
        $this->assertNull(PanelUserLookup::find(str_repeat('9', 200)));
        $this->assertNull(PanelUserLookup::find('50%'), 'a wildcard is no UID');
        $this->assertFalse($this->check(['owner_id' => '1', 'owner_id_uid' => '987654321098765']));
    }

    public function test_an_id_posted_by_hand_without_its_uid_is_refused(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($this->check(['owner_id' => (string) $user->id]), 'no UID at all');
        $this->assertFalse($this->check(['owner_id' => (string) $user->id, 'owner_id_uid' => '']), 'an empty UID');
        $this->assertFalse($this->check(['owner_id' => (string) $user->id, 'owner_id_uid' => ['x']]), 'an array where the UID belongs');
    }

    public function test_an_id_that_is_not_the_one_the_uid_names_is_refused(): void
    {
        $mine = User::factory()->create();
        $other = User::factory()->create();

        $this->assertFalse($this->check(['owner_id' => (string) $other->id, 'owner_id_uid' => $this->uidOf($mine)]));
        $this->assertFalse($this->check(['owner_id' => $mine->id . ' OR 1=1', 'owner_id_uid' => $this->uidOf($mine)]));
        $this->assertFalse($this->check(['owner_id' => '0', 'owner_id_uid' => $this->uidOf($mine)]));
    }

    public function test_the_uid_must_match_whole_not_by_its_first_part(): void
    {
        $user = User::factory()->create();
        $uid = $this->uidOf($user);

        $this->assertNull(PanelUserLookup::find(substr($uid, 0, -1)), 'a prefix of a UID names nobody');
        $this->assertNull(PanelUserLookup::find($uid . '9'), 'a UID with more on the end names nobody');
        $this->assertNull(PanelUserLookup::find(substr($uid, 1)), 'a tail of a UID names nobody');
        $this->assertFalse($this->check(['owner_id' => (string) $user->id, 'owner_id_uid' => substr($uid, 0, -1)]));
    }

    public function test_with_the_uid_add_on_the_whole_uid_matches_not_its_start(): void
    {
        \App\Support\UserPayload::register('uid', 'profile', fn ($user) => $user?->getAttributes()['uid'] ?? null);
        $this->beforeApplicationDestroyed(fn () => \App\Support\UserPayload::flush());
        if (! UserNumber::hasUid()) {
            $this->markTestSkipped('the uid add-on is not switched on in this database');
        }
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['uid' => '48213907']);

        $this->assertSame($user->id, PanelUserLookup::find('48213907')?->id);
        $this->assertNull(PanelUserLookup::find('4821390'), 'the start of a UID names nobody');
        $this->assertNull(PanelUserLookup::find('482139070'), 'a UID with more on the end names nobody');
        $this->assertNull(PanelUserLookup::find((string) $user->id), 'with a UID on the account the small id is not accepted');
    }

    public function test_an_account_bound_to_a_region_does_not_find_a_user_of_another_region(): void
    {
        [$mine, $other] = [1, 2];   // the base has no area column on users: `gender` stands in for it (the scope names the column)
        $near = User::factory()->create(['gender' => $mine]);
        $far = User::factory()->create(['gender' => $other]);

        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-area-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'country', 'created_at' => now(), 'updated_at' => now()]);
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));

        $scope = \Mockery::mock(\App\Contracts\AdminRecordScope::class)->shouldIgnoreMissing();
        $scope->shouldReceive('areaBoundKinds')->andReturn(['none']);   // the base has no registered panel kind: a type no panel owns is 'none', and here it is the area-bound one
        $scope->shouldReceive('scopedIds')->andReturn([$mine]);
        $scope->shouldReceive('ownAreaIds')->andReturn([$mine]);
        $scope->shouldReceive('territoryColumn')->andReturn('gender');
        $this->app->instance(\App\Contracts\AdminRecordScope::class, $scope);

        $this->assertSame([$mine], \App\Admin\Support\AccountPickers::tenantAreaIds(), 'the account is area bound');
        $this->assertSame($near->id, PanelUserLookup::find($this->uidOf($near))?->id, 'a user of its own area is found');
        $this->assertNull(PanelUserLookup::find($this->uidOf($far)), 'a user of another area is not');
        $this->assertFalse($this->check(['owner_id' => (string) $far->id, 'owner_id_uid' => $this->uidOf($far)]), 'and the rule refuses him too');
    }

    public function test_the_lookup_answers_a_panel_account_with_the_least_data(): void
    {
        $this->signInAdmin();
        $user = User::factory()->create();

        $response = $this->getJson('/admin/panel-user-lookup?uid=' . urlencode($this->uidOf($user)));

        $response->assertOk();
        $this->assertSame(['id', 'name', 'uid', 'avatar'], array_keys($response->json('user')));
        $this->assertSame($user->id, $response->json('user.id'));
        $this->getJson('/admin/panel-user-lookup?uid=987654321098765')->assertOk()->assertJson(['user' => null]);
    }

    public function test_the_lookup_refuses_whoever_is_not_a_panel_account(): void
    {
        $user = User::factory()->create();
        $url = '/admin/panel-user-lookup?uid=' . urlencode($this->uidOf($user));

        $guest = $this->getJson($url);
        $this->assertContains($guest->getStatusCode(), [301, 302, 401, 403]);
        $this->assertStringNotContainsString((string) $user->name, $guest->getContent());

        $this->actingAs($user, 'sanctum');
        $app = $this->getJson($url);
        $this->assertContains($app->getStatusCode(), [301, 302, 401, 403]);
        $this->assertStringNotContainsString((string) $user->name, $app->getContent());
    }

    public function test_the_lookup_is_throttled(): void
    {
        $this->signInAdmin();
        $last = 200;
        for ($i = 0; $i < 70 && $last === 200; $i++) {
            $last = $this->getJson('/admin/panel-user-lookup?uid=1')->getStatusCode();
        }

        $this->assertSame(429, $last);
    }

    public function test_a_staff_account_with_one_unrelated_permission_can_look_a_user_up(): void
    {
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-staff-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = DB::table('admin_roles')->insertGetId(['name' => 'QA ' . uniqid(), 'slug' => 'qa-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId(['name' => 'One ' . uniqid(), 'slug' => 'qa-one-' . uniqid(), 'http_method' => 'GET', 'http_path' => '/users', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
        $user = User::factory()->create();

        $this->getJson('/admin/panel-user-lookup?uid=' . urlencode($this->uidOf($user)))->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_the_component_posts_the_id_hidden_and_the_typed_uid(): void
    {
        $user = User::factory()->create();
        $html = \Illuminate\Support\Facades\Blade::render('<x-panel.user-picker name="owner_id" :selected="$u" />', ['u' => $user]);

        $this->assertMatchesRegularExpression('/<input type="hidden" name="owner_id" value="' . $user->id . '"/', $html);
        $this->assertStringContainsString('name="owner_id_uid"', $html);
        $this->assertStringContainsString('value="' . $this->uidOf($user) . '"', $html);
        $this->assertStringContainsString('data-user-picker="', $html);
    }
}
