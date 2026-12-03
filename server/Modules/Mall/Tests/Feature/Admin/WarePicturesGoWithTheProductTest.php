<?php

namespace Modules\Mall\Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Mall\Exceptions\WareInUseException;
use Modules\Mall\Models\Ware;
use Modules\Mall\Support\WarePictures;
use Modules\Mall\Support\WareUsage;
use Modules\Mall\Tests\Support\LogsInAsWareDeleter;
use Modules\Mall\Tests\Support\RequiresFeatures;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * A product's pictures go with the product (voice-room/meow-live-backend#737 left them behind): the panel's delete names no kind and the product
 * form is built per kind, so Form::destroy found no file field and wiped nothing. The store now removes the files of each deleted row itself,
 * by that row's kind, once the row is gone and its transaction has committed, and never a file another product still shows.
 *
 * Every test puts real files on a fake 'admin' disk (the disk the panel uploads to) and looks at the disk, not at a flag.
 */
class WarePicturesGoWithTheProductTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInAsWareDeleter;
    use ProvisionsAdminRbac;
    use RequiresFeatures;

    private const OWNER = 'qa_ware_pictures_feature';

    /** the panel's own delete icon names no kind; the second shape names one, which used to make the form carry the picture fields */
    private const SHAPES = ['the panel as it sends it' => [''], 'naming the kind' => ['?type=4']];

    /** @var list<int> the products a pretend feature still gives as a prize */
    private array $inUse = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }

        $this->openTheStoreAndLogInAsSuperAdmin();
        Storage::fake('admin');

        WareUsage::register(
            self::OWNER,
            fn (): string => 'QA prize screen',
            fn (array $ids): array => array_map(
                fn (int $id): array => ['ware_id' => $id, 'reward' => 'Weekly top 1', 'url' => 'https://example.test/qa-prizes/' . $id],
                array_values(array_intersect($ids, $this->inUse))
            )
        );
    }

    protected function tearDown(): void
    {
        WareUsage::forget(self::OWNER);
        \App\Support\FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('mall');
        parent::tearDown();
    }

    /** a file where the panel's own upload puts it: a picture (the image field) in images/, an animation (the file field) in files/ */
    private function file(string $tag, string $ext = 'png'): string
    {
        $folder = $ext === 'png' ? 'images' : 'files';
        $path = "{$folder}/qa-wpg-{$tag}-" . uniqid() . ".{$ext}";
        Storage::disk('admin')->put($path, 'bytes');

        return $path;
    }

    private function ware(int $type, ?string $picture, ?string $animation): int
    {
        return $this->qaWare(['type' => $type, 'show_img' => $picture, 'img2' => $animation]);
    }

    private function assertOnDisk(string $path, string $why): void
    {
        $this->assertTrue(Storage::disk('admin')->exists($path), "{$why}: {$path} is gone");
    }

    private function assertNotOnDisk(string $path, string $why): void
    {
        $this->assertFalse(Storage::disk('admin')->exists($path), "{$why}: {$path} is still on the disk");
    }

    /** @dataProvider shapes */
    public function test_a_deleted_product_takes_its_picture_and_its_animation_with_it(string $shape): void
    {
        $picture = $this->file('picture');
        $animation = $this->file('animation', 'svga');
        $id = $this->ware(4, $picture, $animation);

        $this->delete("/admin/wares/{$id}{$shape}")->assertJson(['status' => true]);

        $this->assertDatabaseMissing('wares', ['id' => $id]);
        $this->assertNotOnDisk($picture, 'the picture of a deleted product');
        $this->assertNotOnDisk($animation, 'the animation of a deleted product');
    }

    /** @dataProvider shapes */
    public function test_a_batch_removes_the_files_of_every_row_by_the_kind_of_that_row(string $shape): void
    {
        $frame = [$this->file('frame-a'), $this->file('frame-b', 'svga')];
        $profileFrame = [$this->file('pf-a'), $this->file('pf-b', 'svga')];
        $oldKind = [$this->file('old-a'), $this->file('old-b', 'svga')];
        $behaviour = [$this->file('flag-a'), $this->file('flag-b', 'svga')];

        $ids = [
            $this->ware(4, ...$frame),
            $this->ware(28, ...$profileFrame),
            $this->ware(99, ...$oldKind),
            $this->ware(18, ...$behaviour),
        ];

        $this->delete('/admin/wares/' . implode(',', $ids) . $shape)->assertJson(['status' => true]);

        foreach ($ids as $id) {
            $this->assertDatabaseMissing('wares', ['id' => $id]);
        }
        foreach ([$frame, $profileFrame, $oldKind] as $files) {
            foreach ($files as $path) {
                $this->assertNotOnDisk($path, 'a kind that keeps pictures');
            }
        }
        // a behaviour (a flag on a VIP level) keeps no file, so nothing of it is the form's to wipe
        foreach ($behaviour as $path) {
            $this->assertOnDisk($path, 'a kind that keeps no picture');
        }
    }

    public function test_a_bare_name_is_a_placeholder_not_a_file_of_the_product_that_shows_it(): void
    {
        // the form's default and the demo catalogue name a bare 1.png (rows of the seed may hold that very name in this database, so the test
        // names its own); the panel's own uploads sit in a folder (images/, files/)
        $placeholder = 'qa-wpg-placeholder-' . uniqid() . '.png';
        Storage::disk('admin')->put($placeholder, 'placeholder');
        $animation = $this->file('beside-the-placeholder', 'svga');
        $id = $this->ware(4, $placeholder, $animation);

        $this->delete("/admin/wares/{$id}")->assertJson(['status' => true]);

        $this->assertDatabaseMissing('wares', ['id' => $id]);
        $this->assertNotOnDisk($animation, 'the animation the product uploaded');
        $this->assertOnDisk($placeholder, 'the placeholder every new product form shows');
    }

    /**
     * The disk behind the panel's uploads also holds what other features keep there (chat media, avatars) and a column is plain text. A delete
     * removes only what the panel's own upload could have written, a plain path under the image or the file folder; a value that names anything
     * else is no file of the product. The row still goes, and the product's other file (a plain upload) still goes with it.
     *
     * @dataProvider valuesPointingElsewhere
     */
    public function test_a_value_that_is_not_an_upload_of_the_panel_is_never_removed(string $stored, string $victim): void
    {
        Storage::disk('admin')->put($victim, 'what another feature keeps on this disk');
        $animation = $this->file('beside-the-odd-value', 'svga');
        $id = $this->ware(4, $stored, $animation);

        $this->delete("/admin/wares/{$id}")->assertJson(['status' => true]);

        $this->assertDatabaseMissing('wares', ['id' => $id]);
        $this->assertOnDisk($victim, "the file that a picture value of {$stored} reaches");
        $this->assertNotOnDisk($animation, 'the animation of the same product, a plain upload');
    }

    /** @return array<string, array{0:string, 1:string}> the value stored as the picture, and the file on the disk that the disk reads it as */
    public static function valuesPointingElsewhere(): array
    {
        return [
            'a folder of another feature' => ['chat/x.jpg', 'chat/x.jpg'],
            'climbing out of images/ into another folder' => ['images/../chat/x.jpg', 'chat/x.jpg'],
            'climbing out of images/ into files/' => ['images/../files/x.svga', 'files/x.svga'],
            'a leading slash' => ['/images/x.png', 'images/x.png'],
            'a dot part' => ['images/./x.png', 'images/x.png'],
            'backslashes that the disk reads as slashes' => ['images/a\\..\\..\\chat\\x.jpg', 'chat/x.jpg'],
            'a folder name that only starts like images/' => ['images-old/x.png', 'images-old/x.png'],
        ];
    }

    public function test_a_value_that_climbs_out_of_the_disk_deletes_nothing_and_keeps_no_other_file_back(): void
    {
        // the disk refuses a path that leaves its root by throwing, and what throws after the commit is swallowed: it used to stop the files that
        // came after it in the same row
        $outside = dirname(rtrim(Storage::disk('admin')->path(''), '/\\')) . '/qa-outside-' . uniqid() . '.txt';
        file_put_contents($outside, 'a file beside the disk, not on it');

        try {
            $animation = $this->file('beside-the-climb', 'svga');
            $id = $this->ware(4, 'images/../../' . basename($outside), $animation);

            $this->delete("/admin/wares/{$id}")->assertJson(['status' => true]);

            $this->assertDatabaseMissing('wares', ['id' => $id]);
            $this->assertFileExists($outside);
            $this->assertNotOnDisk($animation, 'the animation of the product, which the climbing value must not keep back');
        } finally {
            @unlink($outside);
        }
    }

    /** @dataProvider valuesTheDiskRefuses */
    public function test_a_value_the_disk_refuses_keeps_no_other_file_back(string $stored): void
    {
        // a control character makes the disk throw, and the throw (swallowed after the commit) would leave the animation after it on the disk
        $animation = $this->file('beside-the-refused-value', 'svga');
        $id = $this->ware(4, $stored, $animation);

        $this->delete("/admin/wares/{$id}")->assertJson(['status' => true]);

        $this->assertDatabaseMissing('wares', ['id' => $id]);
        $this->assertNotOnDisk($animation, 'the animation of the product');
    }

    /** @return array<string, array{0:string}> */
    public static function valuesTheDiskRefuses(): array
    {
        return ['a NUL' => ["images/qa\0wpg.png"], 'a line break' => ["images/qa\nwpg.png"], 'a tab' => ["images/qa\twpg.png"]];
    }

    /**
     * The rule itself, one stored value at a time: what WarePictures::of collects from a product's picture column.
     *
     * @dataProvider values
     */
    public function test_only_a_plain_path_under_an_upload_folder_is_a_file_of_the_product(?string $stored, bool $isOne): void
    {
        $ware = (new Ware)->forceFill(['type' => 4, 'show_img' => $stored]);

        $this->assertSame($isOne ? [$stored] : [], WarePictures::of($ware));
    }

    /** @return array<string, array{0:?string, 1:bool}> the stored value, and whether it is a file of the panel's own upload */
    public static function values(): array
    {
        return [
            'a picture in the image folder' => ['images/0a1b2c.png', true],
            'an animation in the file folder' => ['files/0a1b2c.svga', true],
            'a folder inside the image folder' => ['images/2026/11/0a1b2c.png', true],
            'a name with a space and Arabic letters' => ['images/صورة المنتج.png', true],
            'dots inside a name' => ['files/frame.v2.tar.gz', true],

            'nothing' => [null, false],
            'an empty value' => ['', false],
            'a bare name, the placeholder of the form' => ['1.png', false],
            'a folder of another feature' => ['chat/x.jpg', false],
            'the folder alone' => ['images', false],
            'the folder with no name' => ['images/', false],
            'a folder name that only starts like the upload folder' => ['images-old/x.png', false],
            'the folder in another case' => ['Images/x.png', false],
            'a leading slash' => ['/images/x.png', false],
            'an address' => ['https://example.test/images/x.png', false],
            'an empty part' => ['images//x.png', false],
            'a dot part' => ['images/./x.png', false],
            'a dot-dot part inside the folder' => ['images/a/../x.png', false],
            'climbing out into another folder' => ['images/../chat/x.jpg', false],
            'climbing out into the other upload folder' => ['images/../files/x.svga', false],
            'climbing out of the disk' => ['images/../../x.png', false],
            'a hidden name' => ['images/.htaccess', false],
            'backslashes that the disk reads as slashes' => ['images/a\\..\\..\\chat\\x.jpg', false],
            'a backslash in front of the name' => ['images\\x.png', false],
            'a NUL' => ["images/qa\0wpg.png", false],
            'a line break' => ["images/qa\nwpg.png", false],
        ];
    }

    public function test_the_folders_are_the_ones_the_panels_upload_config_names(): void
    {
        config(['admin.upload.directory.image' => '/uploads/pics/', 'admin.upload.directory.file' => 'uploads/docs']);

        $own = ['uploads/pics/qa-wpg-own.png', 'uploads/docs/qa-wpg-own.svga'];
        $oldFolder = 'images/qa-wpg-old-folder.png';
        foreach ([...$own, $oldFolder] as $path) {
            Storage::disk('admin')->put($path, 'bytes');
        }
        $first = $this->ware(4, $own[0], $own[1]);
        $second = $this->ware(4, $oldFolder, null);

        $this->delete("/admin/wares/{$first},{$second}")->assertJson(['status' => true]);

        $this->assertDatabaseMissing('wares', ['id' => $first]);
        $this->assertDatabaseMissing('wares', ['id' => $second]);
        foreach ($own as $path) {
            $this->assertNotOnDisk($path, 'a file under the folders the config names');
        }
        $this->assertOnDisk($oldFolder, 'a folder the config does not name as an upload folder');
    }

    /** the delete icon of a row of the grid (not the batch delete of the screen): the panel's action route, which deletes the model itself */
    private function iconDelete(int $id): \Illuminate\Testing\TestResponse
    {
        return $this->post('/admin/_handle_action_', [
            '_action' => str_replace('\\', '_', \Encore\Admin\Grid\Actions\Delete::class),
            '_model' => str_replace('\\', '_', Ware::class),
            '_key' => (string) $id,
        ]);
    }

    public function test_the_row_icon_takes_the_files_and_a_refusal_after_the_stores_own_leaves_them(): void
    {
        $picture = $this->file('icon');
        $animation = $this->file('icon-anim', 'svga');
        $id = $this->ware(4, $picture, $animation);

        $this->iconDelete($id)->assertOk();

        $this->assertDatabaseMissing('wares', ['id' => $id]);
        $this->assertNotOnDisk($picture, 'the picture of a product deleted from the row icon');
        $this->assertNotOnDisk($animation, 'the animation of a product deleted from the row icon');

        $refusedPicture = $this->file('icon-refused');
        $refused = $this->ware(4, $refusedPicture, null);
        Ware::deleting(function (): void {
            throw new \Exception('QA: another feature holds this product');
        });

        $this->iconDelete($refused)->assertOk();

        $this->assertDatabaseHas('wares', ['id' => $refused]);
        $this->assertOnDisk($refusedPicture, 'the picture of a product the row icon was refused for');
    }

    /** @dataProvider vipScreens */
    public function test_the_vip_product_screens_take_the_files_of_an_exclusive_row_too(string $screen): void
    {
        $this->requireFeatures('Vip');
        DB::table('o_vips')->updateOrInsert(['level' => 7], ['name' => 'QA level', 'price' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $picture = $this->file('vip');
        $animation = $this->file('vip-anim', 'svga');
        $id = $this->qaWare(['type' => 4, 'get_type' => 1, 'level' => 7, 'show_img' => $picture, 'img2' => $animation, 'is_active_for_vip' => 1, 'enable' => 1]);

        // the gifts tab answers with a redirect where the products screen answers with JSON: what counts is what the delete did
        $this->delete("/admin/{$screen}/{$id}");

        $this->assertDatabaseMissing('wares', ['id' => $id]);
        $this->assertNotOnDisk($picture, "the picture of a product deleted from {$screen}");
        $this->assertNotOnDisk($animation, "the animation of a product deleted from {$screen}");
    }

    /** @return array<string, array{0:string}> */
    public static function vipScreens(): array
    {
        return ['the VIP products screen' => ['wares-vips'], 'the VIP gifts tab' => ['ware-gifts']];
    }

    public function test_a_row_deleted_in_code_takes_its_files_too(): void
    {
        $picture = $this->file('code');
        $id = $this->ware(5, $picture, null);

        Ware::findOrFail($id)->delete();

        $this->assertDatabaseMissing('wares', ['id' => $id]);
        $this->assertNotOnDisk($picture, 'a product deleted by $ware->delete()');
    }

    /** @dataProvider shapes */
    public function test_a_picture_another_product_still_shows_stays_until_the_last_of_them_goes(string $shape): void
    {
        $shared = $this->file('shared');
        $firstOwn = $this->file('first-own', 'svga');
        $secondOwn = $this->file('second-own', 'svga');
        $first = $this->ware(4, $shared, $firstOwn);
        $second = $this->ware(4, $shared, $secondOwn);

        $this->delete("/admin/wares/{$first}{$shape}")->assertJson(['status' => true]);

        $this->assertDatabaseHas('wares', ['id' => $second]);
        $this->assertNotOnDisk($firstOwn, 'the file only the deleted product showed');
        $this->assertOnDisk($shared, 'a picture the other product still shows');
        $this->assertOnDisk($secondOwn, 'the other product\'s own animation');

        $this->delete("/admin/wares/{$second}{$shape}")->assertJson(['status' => true]);

        $this->assertNotOnDisk($shared, 'the picture, once the last product showing it is gone');
        $this->assertNotOnDisk($secondOwn, 'the second product\'s own animation');
    }

    public function test_a_file_the_other_product_holds_in_the_other_column_is_shared_too(): void
    {
        $file = $this->file('crosswise');
        $asPicture = $this->ware(4, $file, null);
        $asAnimation = $this->ware(4, null, $file);

        $this->delete("/admin/wares/{$asPicture}")->assertJson(['status' => true]);
        $this->assertOnDisk($file, 'a file the other product holds as its animation');

        $this->delete("/admin/wares/{$asAnimation}")->assertJson(['status' => true]);
        $this->assertNotOnDisk($file, 'the file, once no product holds it in any column');
    }

    /** @dataProvider shapes */
    public function test_a_product_a_feature_still_gives_as_a_prize_is_not_deleted_and_keeps_its_files(string $shape): void
    {
        $picture = $this->file('prize');
        $animation = $this->file('prize-anim', 'svga');
        $id = $this->ware(4, $picture, $animation);
        $this->inUse = [$id];

        $this->delete("/admin/wares/{$id}{$shape}")->assertJson(['status' => false]);

        $this->assertDatabaseHas('wares', ['id' => $id]);
        $this->assertOnDisk($picture, 'the picture of a product in use');
        $this->assertOnDisk($animation, 'the animation of a product in use');
    }

    public function test_a_product_a_feature_still_gives_as_a_prize_is_not_deleted_in_code_either(): void
    {
        $picture = $this->file('prize-code');
        $id = $this->ware(4, $picture, null);
        $this->inUse = [$id];

        try {
            Ware::findOrFail($id)->delete();
            $this->fail('a product in use was deleted');
        } catch (WareInUseException) {
            // the refusal is the point
        }

        $this->assertDatabaseHas('wares', ['id' => $id]);
        $this->assertOnDisk($picture, 'the picture of a product in use, deleted in code');
    }

    /** @dataProvider shapes */
    public function test_a_refusal_that_comes_after_the_stores_own_leaves_the_files(string $shape): void
    {
        $picture = $this->file('late');
        $animation = $this->file('late-anim', 'svga');
        $id = $this->ware(4, $picture, $animation);

        // a feature that listens to the product's deleting event after the store did (Room Boom's reward guard is one), and says no
        Ware::deleting(function (): void {
            throw new \Exception('QA: another feature holds this product');
        });
        $response = $this->delete("/admin/wares/{$id}{$shape}");

        $response->assertJson(['status' => false]);
        $this->assertDatabaseHas('wares', ['id' => $id]);
        $this->assertOnDisk($picture, 'the picture of a product another feature refused to delete');
        $this->assertOnDisk($animation, 'the animation of a product another feature refused to delete');
    }

    public function test_a_delete_that_is_rolled_back_leaves_the_files_and_one_that_commits_takes_them(): void
    {
        $kept = $this->file('rolled-back');
        $gone = $this->file('committed');
        $keptId = $this->ware(4, $kept, null);
        $goneId = $this->ware(4, $gone, null);

        try {
            DB::transaction(function () use ($keptId): void {
                Ware::findOrFail($keptId)->delete();
                throw new \RuntimeException('a later step of the same transaction failed');
            });
            $this->fail('the transaction did not fail');
        } catch (\RuntimeException) {
            // rolled back
        }

        $this->assertDatabaseHas('wares', ['id' => $keptId]);
        $this->assertOnDisk($kept, 'the picture of a product whose delete was rolled back');

        DB::transaction(fn () => Ware::findOrFail($goneId)->delete());

        $this->assertDatabaseMissing('wares', ['id' => $goneId]);
        $this->assertNotOnDisk($gone, 'the picture of a product whose delete committed');
    }

    /** @return array<string, array{0:string}> */
    public static function shapes(): array
    {
        return self::SHAPES;
    }
}
