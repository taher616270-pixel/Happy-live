<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Facades\CustomNotification;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Mall\Admin\Support\WareFormFields;
use Modules\Mall\Services\StoreTypes;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The kinds the features sell through the store (owner 2026-11-12): kind 30 is one picture, kind 31 is a pair (show_img = the open one,
 * img2 = the locked one) and the pair is needed whole. Neither shows half image, key or key list.
 */
class WareFormPicturePairTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\Mall\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Mall');
        Queue::fake();
        Http::fake(['*' => Http::response([], 200)]);
        CustomNotification::spy();
        StoreTypes::offer(30, 'mall', 100, null, ['show_img' => 'Background picture']);
        StoreTypes::offer(31, 'mall', 101, null, ['show_img' => 'Open seat picture', 'img2' => 'Locked seat picture']);
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        Cache::forget('app_feature_status_mall');
    }

    protected function tearDown(): void
    {
        StoreTypes::flush();
        parent::tearDown();
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'pair-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'pair',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($id);
    }

    private function png(string $name = 'p.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 10, 10);
    }

    /** @param  array<string, mixed>  $files */
    private function save(int $type, array $files, array $extra = []): ?object
    {
        $name = 'QA-pair-' . uniqid();
        $this->actingAs($this->admin(), 'admin')->post('/admin/wares', $files + $extra + [
            'type' => $type, 'get_type' => 4, 'name' => $name, 'price' => 50, 'expire' => 7, 'enable' => 'on',
        ]);

        return DB::table('wares')->where('name', $name)->first();
    }

    public function test_the_fields_of_the_two_kinds_are_a_picture_and_a_pair_and_nothing_else(): void
    {
        $this->assertSame([WareFormFields::PICTURE], WareFormFields::groups(30));
        $this->assertSame([WareFormFields::PICTURE, WareFormFields::ANIMATION], WareFormFields::groups(31));
        foreach ([30, 31] as $type) {
            foreach ([WareFormFields::HALF, WareFormFields::KEY, WareFormFields::KEY_JSON] as $group) {
                $this->assertFalse(WareFormFields::has($type, $group), "kind {$type} does not read {$group}");
            }
        }
        $this->assertSame(['show_img'], WareFormFields::fileColumns(30));
        $this->assertSame(['show_img', 'img2'], WareFormFields::fileColumns(31), 'a deleted seat leaves neither picture on the disk');
        $this->assertTrue(WareFormFields::needsBothPictures(31));
        $this->assertFalse(WareFormFields::needsBothPictures(30));
        $this->assertFalse(WareFormFields::needsBothPictures(4));
    }

    /** the text of the label of one form control, by the control's name */
    private function labelOf(string $html, string $control): string
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $xpath = new \DOMXPath($doc);
        $label = $xpath->query('//*[@id="' . $control . '-label"]')->item(0);
        $this->assertNotNull($label, "{$control} has a label");

        return trim((string) $label?->textContent);
    }

    public function test_the_form_of_a_known_kind_names_its_pictures_as_its_feature_asked(): void
    {
        $seat = $this->actingAs($this->admin(), 'admin')->get('/admin/wares/create?type=31')->assertOk()->getContent();
        $this->assertSame('Open seat picture', $this->labelOf($seat, 'show_img'));
        $this->assertSame('Locked seat picture', $this->labelOf($seat, 'img2'));

        $background = $this->actingAs($this->admin(), 'admin')->get('/admin/wares/create?type=30')->assertOk()->getContent();
        $this->assertSame('Background picture', $this->labelOf($background, 'show_img'));
    }

    public function test_the_form_of_an_edit_names_the_pictures_by_the_stored_kind(): void
    {
        $id = (int) DB::table('wares')->insertGetId([
            'name' => 'QA-pair-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 31, 'get_type' => 4, 'price' => 100, 'expire' => 7,
            'num' => 1, 'show_img' => 'a.png', 'img2' => 'b.png', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $html = $this->actingAs($this->admin(), 'admin')->get("/admin/wares/{$id}/edit")->assertOk()->getContent();

        $this->assertSame('Open seat picture', $this->labelOf($html, 'show_img'));
        $this->assertSame('Locked seat picture', $this->labelOf($html, 'img2'));
    }

    public function test_the_form_with_no_kind_yet_shows_neutral_words_and_a_kind_without_names_keeps_the_usual_ones(): void
    {
        $all = $this->actingAs($this->admin(), 'admin')->get('/admin/wares/create')->assertOk()->getContent();
        $this->assertSame(__('ware_picture_main'), $this->labelOf($all, 'show_img'));
        $this->assertSame(__('ware_picture_second'), $this->labelOf($all, 'img2'));
        $this->assertNotSame('ware_picture_main', $this->labelOf($all, 'show_img'), 'the key is translated');
        $this->assertNotSame(trans('svg'), $this->labelOf($all, 'img2'));

        $frame = $this->actingAs($this->admin(), 'admin')->get('/admin/wares/create?type=4')->assertOk()->getContent();
        $this->assertSame(trans('img'), $this->labelOf($frame, 'show_img'));
        $this->assertSame(trans('svg'), $this->labelOf($frame, 'img2'));
    }

    public function test_the_names_of_a_feature_that_is_not_installed_are_not_used(): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'ghost_feature'], ['name' => 'ghost_feature', 'status' => 0]);
        Cache::forget('app_feature_status_ghost_feature');
        StoreTypes::offer(32, 'ghost_feature', 102, null, ['show_img' => 'Ghost picture']);

        $this->assertSame([], StoreTypes::pictureLabels(32));
        $this->assertSame(['show_img' => 'Open seat picture', 'img2' => 'Locked seat picture'], StoreTypes::pictureLabels(31));
        $this->assertSame([], StoreTypes::pictureLabels(4), 'a kind of the store itself names nothing');
    }

    public function test_a_kind_whose_feature_is_closed_or_not_there_is_refused_on_save_and_the_stored_kind_stays_editable(): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'ghost_feature'], ['name' => 'ghost_feature', 'status' => 0]);
        Cache::forget('app_feature_status_ghost_feature');
        StoreTypes::offer(32, 'ghost_feature', 102);

        $this->assertNull($this->save(32, ['show_img' => $this->png()]), 'a kind whose feature is closed');
        $this->assertNull($this->save(77, ['show_img' => $this->png()]), 'a kind nobody offered');
        StoreTypes::flush();
        $this->assertNull($this->save(31, ['show_img' => $this->png(), 'img2' => $this->png('l.png')]), 'a kind whose feature is not installed here: nothing offers it');
        $this->assertNotNull($this->save(4, ['show_img' => $this->png()]), 'control: a kind of the store saves');

        // a product that already has the kind keeps it when it is edited, even while its feature is away
        $id = (int) DB::table('wares')->insertGetId([
            'name' => 'QA-pair-old-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 32, 'get_type' => 4, 'price' => 100, 'expire' => 7,
            'num' => 1, 'show_img' => 'a.png', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->admin(), 'admin')->put("/admin/wares/{$id}", ['type' => 32, 'get_type' => 4, 'name' => 'Renamed-' . $id, 'price' => 70, 'expire' => 7, 'enable' => 'on', 'image_type1' => 'png']);
        $this->assertSame('Renamed-' . $id, DB::table('wares')->where('id', $id)->value('name'));
        $this->assertSame(32, (int) DB::table('wares')->where('id', $id)->value('type'));
    }

    public function test_a_pair_kind_is_refused_with_one_picture_and_saved_with_both(): void
    {
        $this->assertNull($this->save(31, ['show_img' => $this->png()]), 'the open picture alone');
        $this->assertNull($this->save(31, ['img2' => $this->png('l.png'), 'image_type1' => 'png']), 'the locked picture alone');

        $both = $this->save(31, ['show_img' => $this->png(), 'img2' => $this->png('l.png')]);

        $this->assertNotNull($both, 'control: the pair saves');
        $this->assertNotEmpty($both->show_img);
        $this->assertNotEmpty($both->img2);
    }

    public function test_a_one_picture_kind_saves_with_one_and_keeps_only_the_fields_it_reads(): void
    {
        $row = $this->save(30, ['show_img' => $this->png()], ['key' => 'injected', 'half_image_profile' => 'on']);

        $this->assertNotNull($row);
        $this->assertEmpty($row->key);
        $this->assertSame(0, (int) $row->half_image_profile);
    }

    public function test_the_other_kinds_still_save_with_one_picture(): void
    {
        $this->assertNotNull($this->save(4, ['show_img' => $this->png()]), 'a frame needs one picture at least');
    }
}
