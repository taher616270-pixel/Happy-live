<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Profile\Entities\ProfileGallary;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The cover photos on the admin's user EDIT form: the pictures the user has are listed (the owner saw "Nothing here yet" over three of them,
 * because the form engine finds a relation by method_exists and a relation a feature adds never answers), each with a remove button that
 * names the picture's id, and a box adds new ones. Saving removes by id (only this user's rows) and adds the uploaded files.
 */
final class AdminUserFormCoversTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function admin(): Admin
    {
        $this->seed(PermissionTypeSeeder::class);
        $tag = 'cf-' . bin2hex(random_bytes(4));
        $adminId = (int) DB::table('admin_users')->insertGetId(['email' => $tag . '@example.test', 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['browse-users', 'show-users', 'edit-users'] as $slug) {
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => DB::table('admin_permissions')->where('slug', $slug)->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::find($adminId);
    }

    /** @return array{User, list<int>} */
    private function userWithCovers(): array
    {
        $user = User::factory()->create();
        $ids = [];
        foreach (['a.png', 'b.png', 'c.png'] as $file) {
            $ids[] = ProfileGallary::create(['user_id' => $user->id, 'img' => 'images/' . $file])->id;
        }

        return [$user, $ids];
    }

    public function test_the_edit_form_lists_the_three_covers_with_a_remove_button_each_and_an_add_box(): void
    {
        [$user, $ids] = $this->userWithCovers();

        $html = $this->actingAs($this->admin(), 'admin')->get("/admin/users/{$user->id}/edit")->assertOk()->getContent();

        $this->assertStringNotContainsString('Nothing here yet', $html);
        foreach (['a.png', 'b.png', 'c.png'] as $file) {
            $this->assertSame(1, substr_count($html, 'images/' . $file . '"'), "{$file} is drawn once");
        }
        foreach ($ids as $id) {
            $this->assertStringContainsString('name="delete_cover[' . $id . ']"', $html);
        }
        $this->assertMatchesRegularExpression('#<input type="file"[^>]*name="cover_files\[\]"[^>]*multiple#', $html);
    }

    public function test_the_fields_of_the_profile_sit_in_their_sections_of_the_user_form(): void
    {
        foreach (['photo' => 'media', 'avatar' => 'media', 'bio' => 'identity', 'cover_photos' => 'profile'] as $key => $section) {
            $this->assertSame($section, \App\Admin\Support\PanelSlots::get('users.form_field', $key)['section'] ?? null, $key);
        }
    }

    public function test_saving_removes_the_named_cover_by_id_and_adds_the_uploaded_one(): void
    {
        Queue::fake();
        Storage::fake(config('filesystems.default'));
        [$user, $ids] = $this->userWithCovers();
        $other = User::factory()->create();
        $theirs = ProfileGallary::create(['user_id' => $other->id, 'img' => 'images/theirs.png'])->id;

        $this->actingAs($this->admin(), 'admin')->put("/admin/users/{$user->id}", [
            'name' => 'Has Covers',
            'delete_cover' => [$ids[1] => '1', $theirs => '1'],
            'cover_files' => [UploadedFile::fake()->image('new.jpg', 40, 40)],
        ])->assertStatus(302);

        $rows = ProfileGallary::where('user_id', $user->id)->pluck('img', 'id')->all();
        $this->assertArrayNotHasKey($ids[1], $rows, 'the named one is gone');
        $this->assertArrayHasKey($ids[0], $rows);
        $this->assertArrayHasKey($ids[2], $rows);
        $this->assertCount(3, $rows, 'two kept and one added');
        $this->assertTrue(ProfileGallary::whereKey($theirs)->exists(), "another user's cover is never removed by this form");
        $this->assertSame('Has Covers', DB::table('users')->where('id', $user->id)->value('name'), 'the covers fields are not columns of the user');
    }
}
