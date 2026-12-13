<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Behaviour of AdminRbacGuard rule 1b for the user lists the FEATURES register (PanelSlots 'user_account.path': ag/users, free-users, ...).
 *
 * OnlyPlatformAdminDeletesUserAccountsTest proves the route is registered in the slot; it passes just the same if the guard stopped reading
 * the slot. Here a real HTTP request is made by a staff member who holds the screen's OWN delete permission (the one
 * EnforceResourcePermission asks for, so that layer lets the request through and only rule 1b can stop it), and what is asserted is the guard's
 * own refusal message, not just a 403 (EnforceResourcePermission's 403 reads differently).
 *
 * The paths are read from the slot and the permission from the controller the route reaches, so a feature that adds a user list is covered
 * without anyone remembering to add a line here.
 */
class AdamUserAccountSlotGuardBehaviourTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function guardMessage(): string
    {
        return __('Only a platform administrator can delete a user account.');
    }

    private function staff(string ...$slugs): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'adam-slot-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'adam slot guard',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId([
                    'name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now(),
                ]);
            DB::table('admin_user_permissions')->insert([
                'user_id' => $id, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function platformAdmin(): Admin
    {
        $admin = $this->staff();
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Admin::flushAllCachedPermissions();

        return $admin;
    }

    /** @return array<string,array{0:string,1:string}> slot path => [route uri template, permission_name of its controller] */
    private function slotScreens(): array
    {
        $screens = [];

        foreach (array_column(PanelSlots::all('user_account.path'), 'path') as $path) {
            foreach (Route::getRoutes()->getRoutes() as $route) {
                if (! in_array('DELETE', $route->methods(), true)) {
                    continue;
                }
                if (! preg_match('#^admin/' . preg_quote($path, '#') . '/\{[^}/]+\}$#', $route->uri())) {
                    continue;
                }
                $controller = $route->getController();
                $name = trim((string) ($controller->permission_name ?? ''));
                if ($name !== '') {
                    $screens[$path] = [$route->uri(), $name];
                    break;
                }
            }
        }

        return $screens;
    }

    private function send(Admin $actor, string $method, string $url, array $body = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($actor, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->call($method, $url, $body);
    }

    private function assertRefusedByRule1b($response, string $what): void
    {
        $this->assertSame(403, $response->getStatusCode(), $what . ': not refused');
        $this->assertStringContainsString($this->guardMessage(), (string) $response->getContent(), $what . ': refused, but not by AdminRbacGuard rule 1b');
    }

    public function test_the_slots_of_agencies_are_mounted_with_a_delete_route(): void
    {
        // not vacuous: the two lists of this feature must resolve to a real DELETE route, or the tests below would loop over nothing
        $screens = $this->slotScreens();

        $this->assertArrayHasKey('ag/users', $screens);
        $this->assertArrayHasKey('free-users', $screens);
    }

    public function test_a_staff_member_with_the_screens_own_delete_permission_cannot_delete_a_user_through_a_slot_path(): void
    {
        $screens = $this->slotScreens();
        $this->assertNotEmpty($screens);

        foreach ($screens as $path => [, $permission]) {
            $victim = User::factory()->create();
            $actor = $this->staff('delete-' . $permission);

            $this->assertRefusedByRule1b($this->send($actor, 'DELETE', "/admin/{$path}/{$victim->id}"), "DELETE {$path}");
            $this->assertRefusedByRule1b($this->send($actor, 'POST', "/admin/{$path}/{$victim->id}", ['_method' => 'DELETE']), "POST _method=DELETE {$path}");
            $this->assertRefusedByRule1b($this->send($actor, 'DELETE', "/admin/{$path}/{$victim->id},{$victim->id}"), "bulk DELETE {$path}");

            $this->assertTrue(User::query()->whereKey($victim->id)->exists(), "a user account was deleted through {$path} by a non-platform admin");
        }
    }

    public function test_the_generic_handle_action_delete_cannot_remove_a_user_for_a_holder_of_a_slot_screens_delete_permission(): void
    {
        foreach ($this->slotScreens() as $path => [, $permission]) {
            $victim = User::factory()->create();
            $actor = $this->staff('delete-' . $permission);

            $response = $this->send($actor, 'POST', '/admin/_handle_action_', [
                '_action' => 'Encore_Admin_Grid_Actions_Delete', '_model' => 'App_Models_User', '_key' => $victim->id,
            ]);

            $this->assertSame(403, $response->getStatusCode(), "generic Delete of a user answered {$response->getStatusCode()} for delete-{$permission} ({$path})");
            $this->assertTrue(User::query()->whereKey($victim->id)->exists(), "a user account was deleted by the generic handle action for delete-{$permission} ({$path})");
        }
    }

    public function test_control_the_platform_admin_is_not_stopped_by_rule_1b(): void
    {
        $victim = User::factory()->create();
        $platform = $this->platformAdmin();

        $response = $this->send($platform, 'DELETE', "/admin/ag/users/{$victim->id}");

        $this->assertStringNotContainsString($this->guardMessage(), (string) $response->getContent(), 'rule 1b must let the platform admin through');
    }

    public function test_control_the_guard_does_not_refuse_every_delete_of_the_permission_holder(): void
    {
        // a delete on a screen that is not a user list is untouched by rule 1b: the same kind of actor, a different resource
        $row = (int) DB::table('delete_accounts')->insertGetId(['title' => 'adam slot control', 'created_at' => now(), 'updated_at' => now()]);
        $actor = $this->staff('delete-delete-account-details');

        $response = $this->send($actor, 'POST', '/admin/_handle_action_', [
            '_action' => 'Encore_Admin_Grid_Actions_Delete', '_model' => 'App_Models_DeleteAccount', '_key' => $row,
        ]);

        $this->assertStringNotContainsString($this->guardMessage(), (string) $response->getContent());
        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_a_get_of_a_slot_path_is_not_refused_by_rule_1b(): void
    {
        // rule 1b is about DELETE only: reading the list must stay open (the screen's own browse permission decides)
        $actor = $this->staff('browse-free-users', 'browse-hosts');

        $response = $this->send($actor, 'GET', '/admin/ag/users');

        $this->assertStringNotContainsString($this->guardMessage(), (string) $response->getContent());
    }
}
