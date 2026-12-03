<?php

namespace Modules\Moment\Tests\Feature\Admin;

use App\Helpers\Common;
use App\Models\Admin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Moment\Entities\Moment;
use Modules\Moment\Entities\MomentCommint;
use Modules\Moment\Entities\MomentGallery;
use Modules\Moment\Entities\MomentLikes;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The panel screen of one moment (GET /admin/moments/{id}): the post, its pictures, the comments (each removable), the likes;
 * and the two actions a moderator takes from the list and from this screen: remove a comment, take the moment down (rows and media).
 */
class MomentAdminShowTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('settings')->updateOrInsert(['key' => 'moment_status'], ['value' => '1', 'updated_at' => now()]);
        Cache::forget('moment_status');
        DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['status' => 1, 'name' => 'moments', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget('app_feature_status_moments');
    }

    private function moment(): Moment
    {
        $moment = Moment::create(['user_id' => $this->makeUser(['name' => 'Layla Author'])->id, 'description' => 'A sunny day at the sea', 'img' => 'images/qa-show-cover.jpg']);
        MomentGallery::insert([['moment_id' => $moment->id, 'image' => 'profile/qa-show-a.jpg', 'created_at' => now(), 'updated_at' => now()]]);

        return $moment;
    }

    private function comment(Moment $moment, string $text): MomentCommint
    {
        return MomentCommint::create(['moment_id' => $moment->id, 'user_id' => $this->makeUser(['name' => 'Omar Commenter'])->id, 'comment' => $text]);
    }

    private function admin(string $tag, array $permissionSlugs): self
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => $tag . '-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-' . $tag,
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId($tag . '-' . uniqid(), ['name' => 'QA ' . $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissionSlugs as $slug) {
            $permId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $this->actingAs(Admin::find($adminId), 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
    }

    public function test_the_screen_shows_the_post_the_comment_and_the_like_in_english(): void
    {
        $moment = $this->moment();
        $this->comment($moment, 'Lovely picture');
        MomentLikes::create(['moment_id' => $moment->id, 'user_id' => $this->makeUser(['name' => 'Huda Liker'])->id]);

        $html = $this->admin('show-en', ['show-moment', 'delete-moment'])->get('/admin/moments/' . $moment->id . '?locale=en')->assertOk()->getContent();

        foreach (['A sunny day at the sea', 'Layla Author', 'Lovely picture', 'Omar Commenter', 'Huda Liker', 'Delete comment', 'Back to moments', 'Pictures'] as $text) {
            $this->assertStringContainsString($text, $html, $text);
        }
        $this->assertStringContainsString('qa-show-a.jpg', $html, 'the gallery picture is shown');
        $this->assertStringNotContainsString('moment::admin.', $html, 'every label is translated');
    }

    public function test_the_screen_speaks_arabic(): void
    {
        $moment = $this->moment();
        $this->comment($moment, 'صورة جميلة');

        $html = $this->admin('show-ar', ['show-moment', 'delete-moment'])->get('/admin/moments/' . $moment->id . '?locale=ar')->assertOk()->getContent();

        foreach (['التعليقات', 'الإعجابات', 'مفيش إعجابات لسه.', 'صورة جميلة'] as $text) {
            $this->assertStringContainsString($text, $html, $text);
        }
        $this->assertStringNotContainsString('moment::admin.', $html);
        $this->assertStringNotContainsString('Delete comment', $html);
    }

    public function test_a_moment_without_pictures_comments_or_likes_says_so(): void
    {
        $moment = Moment::create(['user_id' => $this->makeUser()->id, 'description' => 'Just words']);

        $html = $this->admin('show-empty', ['show-moment'])->get('/admin/moments/' . $moment->id . '?locale=en')->assertOk()->getContent();

        foreach (['This moment has no pictures.', 'No comments yet.', 'No likes yet.'] as $text) {
            $this->assertStringContainsString($text, $html, $text);
        }
    }

    public function test_the_delete_button_is_for_those_who_can_delete(): void
    {
        $moment = $this->moment();
        $this->comment($moment, 'Lovely picture');

        $html = $this->admin('show-readonly', ['show-moment'])->get('/admin/moments/' . $moment->id . '?locale=en')->assertOk()->getContent();

        $this->assertStringContainsString('Lovely picture', $html);
        $this->assertStringNotContainsString('Delete comment', $html);
    }

    public function test_the_screen_is_refused_without_show_moment_and_for_a_missing_moment(): void
    {
        $moment = $this->moment();

        $this->admin('show-none', ['browse-moment'])->get('/admin/moments/' . $moment->id)->assertForbidden();
        $this->admin('show-missing', ['show-moment'])->get('/admin/moments/99999999')->assertNotFound();
    }

    public function test_deleting_a_comment_removes_that_comment_only(): void
    {
        $moment = $this->moment();
        $gone = $this->comment($moment, 'Remove me');
        $kept = $this->comment($moment, 'Keep me');
        $other = $this->comment($this->moment(), 'Another moment');

        $this->admin('del-comment', ['show-moment', 'delete-moment'])
            ->post('/admin/moments/' . $moment->id . '/comments/' . $gone->id . '/delete')
            ->assertRedirect(admin_url('moments/' . $moment->id));

        $this->assertNull(MomentCommint::find($gone->id));
        $this->assertNotNull(MomentCommint::find($kept->id));
        $this->assertNotNull(MomentCommint::find($other->id));
        $this->assertNotNull(Moment::find($moment->id), 'the moment stays');
    }

    public function test_a_comment_is_not_deleted_through_another_moments_url(): void
    {
        $moment = $this->moment();
        $comment = $this->comment($this->moment(), 'Not this one');

        $this->admin('del-wrong', ['show-moment', 'delete-moment'])->post('/admin/moments/' . $moment->id . '/comments/' . $comment->id . '/delete');

        $this->assertNotNull(MomentCommint::find($comment->id));
    }

    public function test_deleting_a_comment_is_refused_without_delete_moment(): void
    {
        $moment = $this->moment();
        $comment = $this->comment($moment, 'Stays');

        $this->admin('del-nope', ['show-moment'])->post('/admin/moments/' . $moment->id . '/comments/' . $comment->id . '/delete')->assertForbidden();

        $this->assertNotNull(MomentCommint::find($comment->id));
    }

    public function test_taking_a_moment_down_removes_its_rows_and_every_picture(): void
    {
        $disk = Storage::fake(Common::webDisk());
        $disk->put('images/qa-show-cover.jpg', 'cover');
        $disk->put('profile/qa-show-a.jpg', 'a');
        $moment = $this->moment();
        $this->comment($moment, 'Goes with it');
        MomentLikes::create(['moment_id' => $moment->id, 'user_id' => $this->makeUser()->id]);

        $this->admin('takedown', ['show-moment', 'delete-moment'])->delete('/admin/moments/' . $moment->id)->assertOk()->assertJson(['status' => true]);

        $this->assertNull(Moment::find($moment->id));
        $this->assertSame(0, MomentGallery::where('moment_id', $moment->id)->count());
        $this->assertSame(0, MomentCommint::where('moment_id', $moment->id)->count());
        $this->assertSame(0, MomentLikes::where('moment_id', $moment->id)->count());
        $disk->assertMissing('images/qa-show-cover.jpg');
        $disk->assertMissing('profile/qa-show-a.jpg');
        $this->admin('takedown-after', ['show-moment'])->get('/admin/moments/' . $moment->id)->assertNotFound();
    }
}
