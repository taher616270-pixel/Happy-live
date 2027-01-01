<?php

namespace Modules\Vip\Tests\Feature\WithStore\Regression;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Vip\Entities\OVip;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The level's OWN two pictures (img, background_img) and a level delete. Encore's Form::destroy() wipes the files of the form's own file
 * fields BEFORE `$model->delete()`; the form of a level delete listed both, so a delete that a later listener on the level's deleting event
 * refused, or whose transaction failed after the pre-checks of the controller, left the row in place without its pictures. Now the form of a
 * delete has no file field (same rule as the products screen: `isDeleting()`), and the pictures go once the delete has COMMITTED
 * (OVip::boot, AfterCommit::guarded).
 */
class VipLevelOwnImagesGoWithTheRowTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** @var bool a listener added after the feature's own refuses the delete */
    private static bool $refuse = false;

    /** @var bool a listener on `deleted`, after the feature's own, fails: the row went and the transaction rolls it back */
    private static bool $failAfterTheRow = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        Storage::fake('admin');

        // every test boots its own application, and with it its own listeners on the model: these two go on AFTER the feature's own (a listener
        // added before the model is first used would run ahead of them, and a failure there would never reach what the feature does after the row)
        new OVip();
        self::$refuse = false;
        self::$failAfterTheRow = false;
        OVip::deleting(function (): void {
            if (self::$refuse) {
                throw new \Exception('QA: another feature holds this level');
            }
        });
        OVip::deleted(function (): void {
            if (self::$failAfterTheRow) {
                throw new \Exception('QA: a step after the row delete failed');
            }
        });

        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-vlo-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-VLO', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]
            + (Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []));
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::findOrFail($adminId), 'admin');
    }

    protected function tearDown(): void
    {
        self::$refuse = false;
        self::$failAfterTheRow = false;

        parent::tearDown();
    }

    /** @return array{id:int, img:?string, bg:?string} a level with its pictures on disk */
    private function level(bool $pictures = true): array
    {
        do {
            $level = random_int(100, 250);
        } while (DB::table('o_vips')->where('level', $level)->exists());

        $img = $bg = null;
        if ($pictures) {
            // where the form puts them: the badge is a file field (files/), the background an image field (images/)
            $img = 'files/qa-badge-' . uniqid() . '.png';
            $bg = 'images/qa-background-' . uniqid() . '.png';
            Storage::disk('admin')->put($img, 'fake-badge-bytes');
            Storage::disk('admin')->put($bg, 'fake-background-bytes');
        }

        $id = DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'qa-vlo-' . uniqid(), 'price' => 100, 'expire' => 30,
            'img' => $img, 'background_img' => $bg, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['id' => $id, 'img' => $img, 'bg' => $bg];
    }

    /** @param array{id:int, img:?string, bg:?string} $level */
    private function assertKept(array $level, string $why): void
    {
        $this->assertDatabaseHas('o_vips', ['id' => $level['id']]);
        $this->assertTrue(Storage::disk('admin')->exists($level['img']), "the badge image is gone: {$why}");
        $this->assertTrue(Storage::disk('admin')->exists($level['bg']), "the background image is gone: {$why}");
    }

    public function test_a_delete_a_later_listener_refuses_keeps_the_row_and_both_pictures(): void
    {
        $level = $this->level();
        self::$refuse = true;

        $response = $this->delete("/admin/ovip/{$level['id']}");

        $this->assertFalse((bool) $response->json('status'), 'the delete was refused');
        $this->assertKept($level, 'a refused delete');
    }

    public function test_a_delete_that_fails_after_the_row_went_rolls_back_and_keeps_both_pictures(): void
    {
        $level = $this->level();
        self::$failAfterTheRow = true;

        $this->delete("/admin/ovip/{$level['id']}");

        $this->assertKept($level, 'a delete rolled back after its row was deleted: the pictures must go after the commit, not in the event');
    }

    public function test_a_delete_that_goes_through_takes_both_pictures_with_the_row(): void
    {
        $level = $this->level();

        $this->delete("/admin/ovip/{$level['id']}")->assertOk()->assertJson(['status' => true]);

        $this->assertDatabaseMissing('o_vips', ['id' => $level['id']]);
        $this->assertFalse(Storage::disk('admin')->exists($level['img']), 'the badge image of a deleted level stays on disk');
        $this->assertFalse(Storage::disk('admin')->exists($level['bg']), 'the background image of a deleted level stays on disk');
    }

    public function test_a_batch_takes_the_pictures_of_every_level_in_it(): void
    {
        $a = $this->level();
        $b = $this->level();

        $this->delete("/admin/ovip/{$a['id']},{$b['id']}")->assertOk()->assertJson(['status' => true]);

        foreach ([$a, $b] as $level) {
            $this->assertDatabaseMissing('o_vips', ['id' => $level['id']]);
            $this->assertFalse(Storage::disk('admin')->exists($level['img']));
            $this->assertFalse(Storage::disk('admin')->exists($level['bg']));
        }
    }

    public function test_the_pictures_a_delete_names_in_its_request_are_not_the_levels_files(): void
    {
        $level = $this->level();
        $other = 'ovip/qa-someone-elses-' . uniqid() . '.png';
        Storage::disk('admin')->put($other, 'not a level picture');

        $this->delete("/admin/ovip/{$level['id']}", ['img' => $other, 'background_img' => $other, '_file_del_' => $other])->assertOk()->assertJson(['status' => true]);

        $this->assertTrue(Storage::disk('admin')->exists($other), 'a delete removed a file the request named, not one the level owns');
    }

    /**
     * The disk behind the panel's uploads also holds what other features keep there (chat media, avatars) and a column is plain text. A delete
     * removes only what the panel's own upload could have written, a plain path under the image or the file folder; a value that names anything
     * else is no picture of the level (the store keeps the same rule for the pictures of a product). The row still goes. Both columns hold the
     * odd value, so a rule kept on one column only leaves the other to take the file. The values the rule refuses are all in LevelPicturesRuleTest.
     *
     * @dataProvider valuesPointingElsewhere
     */
    public function test_a_value_that_is_not_an_upload_of_the_panel_is_never_removed(string $stored, string $victim): void
    {
        Storage::disk('admin')->put($victim, 'what another feature keeps on this disk');
        $level = $this->level();
        DB::table('o_vips')->where('id', $level['id'])->update(['img' => $stored, 'background_img' => $stored]);

        $this->delete("/admin/ovip/{$level['id']}")->assertOk()->assertJson(['status' => true]);

        $this->assertDatabaseMissing('o_vips', ['id' => $level['id']]);
        $this->assertTrue(Storage::disk('admin')->exists($victim), "the file that a picture value of {$stored} reaches");
    }

    /** @return array<string, array{0:string, 1:string}> the value stored as the pictures, and the file on the disk that the disk reads it as */
    public static function valuesPointingElsewhere(): array
    {
        return [
            'a folder of another feature' => ['chat/x.jpg', 'chat/x.jpg'],
            'climbing out of images/ into another folder' => ['images/../chat/x.jpg', 'chat/x.jpg'],
        ];
    }

    public function test_a_value_the_disk_refuses_keeps_no_other_file_back(): void
    {
        // a control character makes the disk throw, and what throws after the commit is swallowed: it must not leave the other picture behind it
        $level = $this->level();
        DB::table('o_vips')->where('id', $level['id'])->update(['img' => "files/a\x01b.png"]);

        $this->delete("/admin/ovip/{$level['id']}")->assertOk()->assertJson(['status' => true]);

        $this->assertDatabaseMissing('o_vips', ['id' => $level['id']]);
        $this->assertFalse(Storage::disk('admin')->exists($level['bg']), 'the background image stays on disk behind a value the disk refuses');
    }

    public function test_a_level_with_no_picture_or_a_missing_file_deletes_clean(): void
    {
        $none = $this->level(false);
        $gone = $this->level();
        Storage::disk('admin')->delete([$gone['img'], $gone['bg']]);

        $this->delete("/admin/ovip/{$none['id']},{$gone['id']}")->assertOk()->assertJson(['status' => true]);

        $this->assertDatabaseMissing('o_vips', ['id' => $none['id']]);
        $this->assertDatabaseMissing('o_vips', ['id' => $gone['id']]);
    }

    public function test_the_level_form_still_has_its_two_picture_fields(): void
    {
        $level = $this->level();
        $this->app['auth']->forgetGuards();
        $admin = Admin::findOrFail(DB::table('admin_users')->orderByDesc('id')->value('id'));

        $html = (string) $this->actingAs($admin, 'admin')->get("/admin/ovip/{$level['id']}/edit")->assertOk()->getContent();

        $this->assertStringContainsString('name="img"', $html, 'the badge image field is gone from the form');
        $this->assertStringContainsString('name="background_img"', $html, 'the background image field is gone from the form');
    }
}
