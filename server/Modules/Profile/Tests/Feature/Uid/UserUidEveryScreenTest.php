<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Uid;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The UID check ignores the row being edited on every screen that saves a user, whatever the screen calls its route parameter:
 * admin/users {user}, admin/free-users {free_user} (family-users answers 404 to a save: UserFamilyController::update aborts). A save with the person's own UID passes,
 * another person's UID is refused.
 */
final class UserUidEveryScreenTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function signIn(): void
    {
        $tag = 'ues-' . bin2hex(random_bytes(4));
        $adminId = (int) DB::table('admin_users')->insertGetId(['email' => $tag . '@example.test', 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All ' . $tag, 'slug' => '*-' . $tag, 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::find($adminId), 'admin');
    }

    /** @return array<string, array{string}> */
    public static function screens(): array
    {
        return ['users' => ['admin/users'], 'free users' => ['admin/free-users']];
    }

    private function uidOf(User $user): string
    {
        return (string) DB::table('users')->where('id', $user->id)->value('uid');
    }

    private function person(): User
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['uid' => (string) random_int(10000000, 99999999)]);

        return $user;
    }

    /** @dataProvider screens */
    public function test_saving_a_user_with_his_own_uid_passes_on_every_screen(string $screen): void
    {
        $this->signIn();
        $user = $this->person();
        $uid = $this->uidOf($user);

        $this->put("/{$screen}/{$user->id}", ['name' => 'Same Uid', 'uid' => $uid])->assertSessionDoesntHaveErrors('uid');

        $this->assertSame('Same Uid', DB::table('users')->where('id', $user->id)->value('name'));
        $this->assertSame($uid, $this->uidOf($user));
    }

    /** @dataProvider screens */
    public function test_another_persons_uid_is_refused_on_every_screen(string $screen): void
    {
        $this->signIn();
        $user = $this->person();
        $other = $this->person();
        $before = $this->uidOf($user);

        $this->put("/{$screen}/{$user->id}", ['name' => 'Takes It', 'uid' => $this->uidOf($other)])->assertSessionHasErrors('uid');

        $this->assertSame($before, $this->uidOf($user));
        $this->assertNotSame('Takes It', DB::table('users')->where('id', $user->id)->value('name'));
    }
}
