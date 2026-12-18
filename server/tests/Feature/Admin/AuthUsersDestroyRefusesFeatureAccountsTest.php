<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * DELETE /admin/auth/users/{id} is the platform panel's page. A row a feature owns (a BD, a country or region manager and their sub-accounts)
 * is deleted from that feature's own page: here only the generic observer would run, and the app id, the agencies and the is_bd flag stay behind.
 * The actors are the two that reach the route: a staff account holding only delete-auth-users, and a `*` holder.
 */
class AuthUsersDestroyRefusesFeatureAccountsTest extends TestCase
{
    use DatabaseTransactions, ProvisionsAdminRbac;

    private function permission(string $slug): int
    {
        $id = DB::table('admin_permissions')->where('slug', $slug)->value('id');

        return (int) ($id ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]));
    }

    private function account(?string $type, array $extra = []): int
    {
        return (int) DB::table('admin_users')->insertGetId(array_merge([
            'email' => 'qa-fa-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA ' . ($type ?? 'typeless'), 'type' => $type,
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    private function actor(string ...$slugs): Admin
    {
        $role = $this->adminRoleId('qa-fa-' . uniqid(), ['name' => 'QA fa', 'type' => 'admin']);
        foreach ($slugs as $slug) {
            DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $this->permission($slug), 'created_at' => now(), 'updated_at' => now()]);
        }
        $id = $this->account('employee');
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();

        return Admin::findOrFail($id);
    }

    /** @return array<string, array{0: Admin}> */
    private function actors(): array
    {
        return ['staff holding delete-auth-users' => $this->actor('browse-auth-users', 'delete-auth-users'), 'wildcard holder' => $this->actor('*')];
    }

    private function destroy(Admin $actor, string $ids): \Illuminate\Testing\TestResponse
    {
        $this->actingAs($actor, 'admin');

        // an AJAX call that is not Pjax: a refusal answers instead of exit()ing the test process
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->delete('/admin/auth/users/' . $ids);
    }

    private function gone(int $id): bool
    {
        return DB::table('admin_users')->where('id', $id)->whereNotNull('deleted_at')->exists() || ! DB::table('admin_users')->where('id', $id)->exists();
    }

    public function test_the_route_deletes_a_platform_account_for_both_actors(): void
    {
        foreach ($this->actors() as $label => $actor) {
            $target = $this->account('employee');

            $this->destroy($actor, (string) $target);

            $this->assertTrue($this->gone($target), "{$label}: the route must be reachable and delete a platform account, or the refusals below prove nothing");
        }
    }

    public function test_a_row_a_feature_owns_is_not_deleted_from_this_page(): void
    {
        foreach ($this->actors() as $label => $actor) {
            foreach (['bd', 'sub_region', 'sub_country', 'country', 'region'] as $type) {
                $user = (int) DB::table('users')->insertGetId(['name' => 'qa-fa-u', 'uid' => random_int(10000000, 99999999), 'created_at' => now(), 'updated_at' => now()]);
                $target = $this->account($type, ['app_id' => (string) $user]);

                $response = $this->destroy($actor, (string) $target);

                $this->assertFalse($this->gone($target), "{$label}: a {$type} row was deleted from auth/users");
                $this->assertSame(['error' => '', 'message' => __('This account belongs to a feature page. Delete it from there.')], $response->json(), "{$label}: {$type} is refused in the shape of 'admin cant be deleted' ({error,message})");
                $this->assertSame((string) $user, (string) DB::table('admin_users')->where('id', $target)->value('app_id'), "{$label}: the {$type}'s app id was cleared");
            }
        }
    }

    public function test_a_feature_row_cannot_ride_in_a_batch_behind_a_platform_one(): void
    {
        foreach ($this->actors() as $label => $actor) {
            $platform = $this->account('employee');
            $feature = $this->account('bd');

            foreach (["{$platform},{$feature}", "{$feature},{$platform}"] as $ids) {
                $this->destroy($actor, $ids);

                $this->assertFalse($this->gone($feature), "{$label}: the feature row went with batch {$ids}");
                $this->assertFalse($this->gone($platform), "{$label}: the batch {$ids} was not refused as a whole");
            }
        }
    }

    public function test_a_typeless_account_is_still_deleted_here(): void
    {
        $target = $this->account(null);

        $this->destroy($this->actor('*'), (string) $target);

        $this->assertTrue($this->gone($target), 'a row no feature owns is not widened into a refusal');
    }

    public function test_the_grid_delete_button_refuses_a_row_a_feature_owns_and_keeps_it(): void
    {
        foreach ($this->actors() as $label => $actor) {
            $this->actingAs($actor, 'admin');
            $action = new \App\Admin\Actions\DeleteUser();

            foreach (['bd', 'sub_region', 'sub_country', 'country', 'region'] as $type) {
                $target = $this->account($type);
                $row = Admin::findOrFail($target);

                $this->assertFalse($action->authorize($actor, $row), "{$label}: the button is allowed on a {$type} row");
                $action->handle($row);
                $this->assertFalse($this->gone($target), "{$label}: handle() deleted a {$type} row");
            }

            $platform = $this->account('employee');
            $this->assertTrue($action->authorize($actor, Admin::findOrFail($platform)), "{$label}: the button must still be allowed on a platform account");
        }
    }
}
