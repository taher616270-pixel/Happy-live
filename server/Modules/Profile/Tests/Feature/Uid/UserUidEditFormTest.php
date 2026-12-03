<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Uid;

use App\Models\Admin;
use App\Models\User;
use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The UID field of the admin's user edit page: it is called UID, saving a user without touching his number passes (the uniqueness check
 * ignores the same user: the owner saved and was told the number was taken), and another user's number is refused naming the UID.
 */
final class UserUidEditFormTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function admin(): Admin
    {
        $this->seed(PermissionTypeSeeder::class);
        $tag = 'uu-' . bin2hex(random_bytes(4));
        $adminId = (int) DB::table('admin_users')->insertGetId(['email' => $tag . '@example.test', 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['browse-users', 'show-users', 'edit-users'] as $slug) {
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => DB::table('admin_permissions')->where('slug', $slug)->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::find($adminId);
    }

    private function uidOf(User $user): string
    {
        return (string) DB::table('users')->where('id', $user->id)->value('uid');
    }

    public function test_the_edit_page_labels_the_field_UID(): void
    {
        $user = User::factory()->create();

        $html = $this->actingAs($this->admin(), 'admin')->get("/admin/users/{$user->id}/edit")->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<label[^>]*for="uid"[^>]*>UID<#', $html);
    }

    public function test_the_form_shows_the_uid_column_never_the_id_and_saving_it_unchanged_keeps_it(): void
    {
        $user = User::factory()->create();
        $uid = (string) random_int(5000000, 5999999);
        DB::table('users')->where('id', $user->id)->update(['uid' => $uid]);

        $html = $this->actingAs($this->admin(), 'admin')->get("/admin/users/{$user->id}/edit")->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<input[^>]*name="uid"[^>]*value="' . $uid . '"#', $html);
        $this->assertDoesNotMatchRegularExpression('#<input[^>]*name="uid"[^>]*value="' . $user->id . '"#', $html);

        $this->actingAs($this->admin(), 'admin')->put("/admin/users/{$user->id}", ['name' => 'Kept', 'uid' => $uid])->assertSessionDoesntHaveErrors();
        $this->assertSame($uid, $this->uidOf($user));
        $this->assertNotSame((string) $user->id, $this->uidOf($user));
    }

    public function test_a_person_with_no_uid_gets_an_empty_box_not_his_id(): void
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['uid' => null]);

        $html = $this->actingAs($this->admin(), 'admin')->get("/admin/users/{$user->id}/edit")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<input[^>]*name="uid"[^>]*value=""#', $html, 'the model reader would have shown ' . $user->id);
    }

    public function test_saving_a_user_with_his_own_number_unchanged_passes(): void
    {
        $user = User::factory()->create();
        $uid = $this->uidOf($user);

        $response = $this->actingAs($this->admin(), 'admin')->put("/admin/users/{$user->id}", ['name' => 'Same Number', 'uid' => $uid]);

        $response->assertSessionDoesntHaveErrors('uid');
        $this->assertSame('Same Number', DB::table('users')->where('id', $user->id)->value('name'));
        $this->assertSame($uid, $this->uidOf($user));
    }

    public function test_another_users_number_is_refused_and_the_message_says_UID(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $before = $this->uidOf($user);

        $response = $this->actingAs($this->admin(), 'admin')->put("/admin/users/{$user->id}", ['name' => 'Takes It', 'uid' => $this->uidOf($other)]);

        $response->assertSessionHasErrors('uid');
        $message = (string) (session('errors')->get('uid')[0] ?? '');
        $this->assertStringContainsString('UID', $message);
        $this->assertStringNotContainsStringIgnoringCase('الآيدي', $message);
        $this->assertSame($before, $this->uidOf($user), 'nothing was saved');
    }
}
