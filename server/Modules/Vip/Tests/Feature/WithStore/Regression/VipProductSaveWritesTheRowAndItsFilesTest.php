<?php

namespace Modules\Vip\Tests\Feature\WithStore\Regression;

use App\Models\Admin;
use App\Services\Media\MediaTypeDetector;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Every update on the VIP products screen (wares-vips) reads the field table of VipWareFormFields before the form is built, to drop the posted
 * fields the product's kind does not own. The table still named a special-id group whose constant the separation had removed, so that read
 * threw ("Undefined constant self::SPECIAL_ID") and every update was a 500 that changed nothing: the edit form, the grid's switches for enable
 * and active-for-VIP, the quick edit of the name. A create never reads the table, so it kept working and nobody saw it.
 *
 * The cases send the saves the way the panel does and look at the row and at the disk (a fake 'admin' disk, real image bytes):
 *  - the saves the grid makes reach the row, and touch nothing else of it (the quick edit posts a field called `value`: a table that scrubs
 *    the special-id fields would take the new name away from it);
 *  - an edit with a new picture and animation stores both where the panel puts an upload and takes the old two off the disk;
 *  - a create with both stores them (the delete's rule of "no file field in the form" must stay a delete's: a save builds its form from the kind);
 *  - no save of this screen writes a special-id column: the form defines none and a form writes the fields it defines, so dropping the group
 *    from the table lost no guard, and this pins it.
 * Every case runs its shapes inside one test (the app is booted once) and every shape that goes wrong is named in the failure.
 */
class VipProductSaveWritesTheRowAndItsFilesTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** a kind the screen may be asked for: one with a privilege row (without it the screen ignores the type in a request) */
    private const KIND = 4;

    /** the columns of the special id: this screen has no field for them, so a save of it must never write them */
    private const SPECIAL_ID_COLUMNS = ['value', 'category_id', 'id_animation', 'id_color'];

    /** where the panel's own upload puts a file: the column's name and twelve random characters, the extension read from the bytes */
    private const STORED_PICTURE = '#^images/show_img_[A-Za-z0-9]{12}\.png$#';
    private const STORED_ANIMATION = '#^files/img2_[A-Za-z0-9]{12}\.png$#';

    /** what a grid save must leave as it was, apart from the column it changes */
    private const WATCHED = ['name', 'type', 'level', 'enable', 'is_active_for_vip', 'show_img', 'img2', 'image_type'];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('mall');
        Storage::fake('admin');

        DB::table('vip_privileges')->updateOrInsert(['type' => self::KIND], ['name' => 'QA frame', 'created_at' => now(), 'updated_at' => now()]);

        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-vps-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-VPS', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]
            + (Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []));
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::findOrFail($adminId), 'admin');
    }

    protected function tearDown(): void
    {
        \App\Support\FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('mall');

        parent::tearDown();
    }

    /** @return array{0:int, 1:string, 2:string} an exclusive VIP row with its picture in images/ and its animation in files/, both really on the disk */
    private function product(string $tag): array
    {
        $picture = 'images/qa-vps-' . $tag . '-' . uniqid() . '.png';
        $animation = 'files/qa-vps-' . $tag . '-' . uniqid() . '.svga';
        Storage::disk('admin')->put($picture, 'bytes');
        Storage::disk('admin')->put($animation, 'bytes');

        $id = DB::table('wares')->insertGetId([
            'name' => 'qa-vps-' . $tag . '-' . uniqid(), 'get_type' => 1, 'type' => self::KIND, 'level' => 7, 'price' => 0, 'expire' => 30,
            'show_img' => $picture, 'img2' => $animation, 'image_type' => 'svga', 'is_active_for_vip' => 1, 'enable' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$id, $picture, $animation];
    }

    /** what the edit and the create form post for a product of the kind, with a new picture and a new animation */
    private function formWithFiles(string $name, int $level): array
    {
        return [
            'type' => self::KIND, 'get_type' => 1, 'name' => $name, 'level' => $level, 'price' => 0, 'expire' => 7,
            'show_img' => UploadedFile::fake()->image('picture.png', 10, 10),
            'img2' => UploadedFile::fake()->image('animation.png', 10, 10), 'image_type' => 'image',
        ];
    }

    private function answer(TestResponse $response): string
    {
        return 'http ' . $response->getStatusCode() . ($response->exception !== null ? ' ' . substr($response->exception->getMessage(), 0, 120) : '');
    }

    /** @return string[] what is wrong with the files a save stored for the row: where they went, that they are on the disk, the type read from the bytes */
    private function problemsOfTheStoredFiles(TestResponse $response, ?object $row): array
    {
        if ($row === null) {
            return ['the row is not there (' . $this->answer($response) . ')'];
        }

        $problems = [];
        if ($response->exception !== null) {
            $problems[] = 'the save answered with an error (' . $this->answer($response) . ')';
        }
        foreach (['show_img' => self::STORED_PICTURE, 'img2' => self::STORED_ANIMATION] as $column => $pattern) {
            $path = (string) $row->{$column};
            if (preg_match($pattern, $path) !== 1) {
                $problems[] = "{$column} is not where the panel puts an upload: " . json_encode($row->{$column});
            } elseif (! Storage::disk('admin')->exists($path)) {
                $problems[] = "{$column} names {$path}, which is not on the disk";
            }
        }
        if ($row->image_type !== MediaTypeDetector::IMAGE) {
            $problems[] = 'image_type is ' . json_encode($row->image_type) . ', not the type of the uploaded bytes';
        }

        return $problems;
    }

    public function test_the_saves_the_grid_makes_reach_the_row_and_touch_nothing_else(): void
    {
        $renamed = 'qa-vps-renamed-' . uniqid();
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        /** @var array<string, array{0: callable(int): TestResponse, 1: array<string, mixed>}> the way each arrives, and the column it must change */
        $shapes = [
            'the enable switch as the grid posts it' => [
                fn (int $id): TestResponse => $this->post("/admin/wares-vips/{$id}", ['_method' => 'PUT', '_edit_inline' => true, 'enable' => 0], $ajax),
                ['enable' => 0],
            ],
            'the enable switch as the form posts it' => [
                fn (int $id): TestResponse => $this->post("/admin/wares-vips/{$id}", ['_method' => 'PUT', 'enable' => 'off']),
                ['enable' => 0],
            ],
            'the active-for-VIP switch as the grid posts it' => [
                fn (int $id): TestResponse => $this->post("/admin/wares-vips/{$id}", ['_method' => 'PUT', '_edit_inline' => true, 'is_active_for_vip' => 0], $ajax),
                ['is_active_for_vip' => 0],
            ],
            'the quick edit of the name' => [
                fn (int $id): TestResponse => $this->post("/admin/wares-vips/{$id}", ['_method' => 'PUT', '_editable' => 1, 'name' => 'name', 'value' => $renamed, 'p' . 'k' => $id]),
                ['name' => $renamed],
            ],
        ];

        $problems = [];
        foreach ($shapes as $label => [$send, $changes]) {
            [$id] = $this->product('grid');
            $before = (array) DB::table('wares')->where('id', $id)->first();

            $response = $send($id);

            $after = (array) DB::table('wares')->where('id', $id)->first();
            foreach ($changes as $column => $want) {
                if ((string) $after[$column] !== (string) $want) {
                    $problems[] = "{$label}: {$column} is " . json_encode($after[$column]) . ', not ' . json_encode($want) . ' (' . $this->answer($response) . ')';
                }
            }
            foreach (array_diff(self::WATCHED, array_keys($changes)) as $column) {
                if ($after[$column] !== $before[$column]) {
                    $problems[] = "{$label}: {$column} was changed by the save, " . json_encode($before[$column]) . ' to ' . json_encode($after[$column]);
                }
            }
        }

        $this->assertSame([], $problems);
    }

    public function test_an_edit_with_a_new_picture_and_animation_stores_both_and_takes_the_old_ones_off_the_disk(): void
    {
        [$id, $oldPicture, $oldAnimation] = $this->product('edit');

        $response = $this->put("/admin/wares-vips/{$id}", $this->formWithFiles('qa-vps-edited-' . uniqid(), 7));

        $problems = $this->problemsOfTheStoredFiles($response, DB::table('wares')->where('id', $id)->first());
        if (Storage::disk('admin')->exists($oldPicture)) {
            $problems[] = 'the old picture is still on the disk: the edit did not replace it';
        }
        if (Storage::disk('admin')->exists($oldAnimation)) {
            $problems[] = 'the old animation is still on the disk: the edit did not replace it';
        }

        $this->assertSame([], $problems);
    }

    public function test_a_new_product_with_a_picture_and_an_animation_stores_both(): void
    {
        $name = 'qa-vps-new-' . uniqid();

        $response = $this->post('/admin/wares-vips', $this->formWithFiles($name, 3));

        $this->assertSame([], $this->problemsOfTheStoredFiles($response, DB::table('wares')->where('name', $name)->first()));
    }

    public function test_a_save_of_this_screen_never_writes_a_special_id_column(): void
    {
        $columns = array_values(array_filter(self::SPECIAL_ID_COLUMNS, fn (string $column): bool => Schema::hasColumn('wares', $column)));
        if ($columns === []) {
            $this->markTestSkipped('the wares table has no special-id column here');
        }
        $posted = ['value' => 'QA-ZZ-' . uniqid(), 'category_id' => 77, 'id_animation' => 'glow', 'id_color' => '#112233'];

        $problems = [];

        [$id] = $this->product('special');
        $before = (array) DB::table('wares')->where('id', $id)->first();
        $renamed = 'qa-vps-special-' . uniqid();
        $edit = $this->put("/admin/wares-vips/{$id}", ['type' => self::KIND, 'get_type' => 1, 'name' => $renamed, 'level' => 7, 'expire' => 30] + $posted);
        $after = (array) DB::table('wares')->where('id', $id)->first();
        if ($after['name'] !== $renamed) {
            $problems[] = 'the edit did not reach the row (' . $this->answer($edit) . ')';
        }
        foreach ($columns as $column) {
            if ($after[$column] !== $before[$column]) {
                $problems[] = "the edit wrote {$column}: " . json_encode($before[$column]) . ' to ' . json_encode($after[$column]);
            }
        }

        $created = 'qa-vps-special-new-' . uniqid();
        $create = $this->post('/admin/wares-vips', $this->formWithFiles($created, 3) + $posted);
        $row = DB::table('wares')->where('name', $created)->first();
        if ($row === null) {
            $problems[] = 'the create did not make the row (' . $this->answer($create) . ')';
        } else {
            foreach ($columns as $column) {
                if (! empty($row->{$column})) {
                    $problems[] = "the create wrote {$column}: " . json_encode($row->{$column});
                }
            }
        }

        $this->assertSame([], $problems);
    }
}
