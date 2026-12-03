<?php

namespace Modules\Mall\Tests\Feature\Admin;

use Modules\Mall\Admin\Support\WareFormFields;
use Modules\SpecialId\Enums\SpecialIdAnimation;
use App\Facades\CustomNotification;
use App\Models\Admin;
use Modules\Mall\Services\StoreTypes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#737 (owner 2026-10-09): the product form shows what the product's kind reads and nothing else.
 * The special ID has no picture, no animation file, no "advanced settings": it is a value, a category, an effect from the fixed
 * library, a colour and a duration.
 *
 * What each kind reads is on the issue; the table below is that inventory, written out so a field that creeps back in fails here.
 */
class WareFormShowsOnlyTheTypesFieldsTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Mall\Tests\Support\RequiresFeatures;
    use ProvisionsAdminRbac;

    private const COMMON = ['type', 'name', 'title', 'price', 'expire'];

    /** every field a kind may own */
    private const OWNED = [
        'show_img', 'img2', 'image_type1', 'half_image_profile', 'key', 'key_json',
        'value', 'category_id', 'id_animation', 'id_color',
    ];

    /** the inventory, by kind: the fields its form carries beyond the common ones */
    private const EXPECTED = [
        4 => ['show_img', 'img2', 'image_type1'],
        5 => ['show_img', 'img2', 'image_type1'],
        6 => ['show_img', 'img2', 'image_type1'],
        12 => ['show_img', 'img2', 'image_type1', 'key', 'key_json'],
        28 => ['show_img', 'img2', 'image_type1', 'half_image_profile'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake(['*' => Http::response([], 200)]);
        CustomNotification::spy();
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'pr737-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'pr737',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($id);
    }

    private function ware(int $type, array $extra = []): int
    {
        return (int) DB::table('wares')->insertGetId($extra + [
            'name' => 'QA-737-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4,
            'price' => 100, 'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function newValue(): string
    {
        return 'Q' . strtoupper(substr(uniqid(), -7));
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->image('p.png', 10, 10);
    }

    /** the names of the form controls on the page */
    private function controls(string $html): array
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $names = [];
        $query = '//form[contains(@class,"form-horizontal")]//*[self::input or self::select or self::textarea][@name]';
        foreach ((new \DOMXPath($doc))->query($query) as $el) {
            $names[] = preg_replace('/\[.*$/', '', $el->getAttribute('name'));
        }

        return array_values(array_unique($names));
    }

    /**
     * ONE form for every kind (owner 2026-11-08): every media control is on the page and the type picked in it shows the ones its kind reads.
     * What a kind reads is the table WareFormFields::map() puts on the page, so that is what is compared with the inventory.
     */
    private function assertFormCarries(int $type, array $names): void
    {
        foreach (self::COMMON as $field) {
            $this->assertContains($field, $names, "kind {$type} lacks the common field {$field}");
        }
        foreach (['show_img', 'img2', 'image_type1', 'half_image_profile'] as $field) {
            $this->assertContains($field, $names, "the one form carries {$field} for every kind");
        }

        $shown = [];
        foreach (WareFormFields::groups($type) as $group) {
            array_push($shown, ...WareFormFields::columns()[$group]);
        }
        $extra = array_values(array_intersect($shown, self::OWNED));
        sort($extra);
        $want = self::EXPECTED[$type];
        sort($want);
        $this->assertSame($want, $extra, "kind {$type}: the type's own fields");
    }

    protected function tearDown(): void
    {
        \App\Admin\Support\PanelSlots::forget('mall.buy_gate', 'test');
        parent::tearDown();
    }

    public function test_the_buy_with_a_level_field_shows_only_while_a_feature_registered_the_gate(): void
    {
        $admin = $this->admin();
        $before = $this->controls($this->actingAs($admin, 'admin')->get('/admin/wares/create?type=4')->assertOk()->getContent());
        // beside the VIP feature the gate is already registered (the field is the point of it); alone, nobody has registered one
        if (\App\Support\FeatureSwitchModules::featureInstalled('vip')) {
            $this->assertContains('level', $before, 'the VIP registered the gate: the field is there');
        } else {
            $this->assertNotContains('level', $before, 'no gate registered: no field');
        }

        if (\App\Support\FeatureSwitchModules::featureInstalled('vip')) {
            return; // the VIP's own gate is the one the form reads; the shape of a gate is judged alone, with the test's own
        }

        \App\Admin\Support\PanelSlots::register('mall.buy_gate', 'test', 'mall', ['label' => 'level', 'levels' => fn () => [3, 1, 3]]);
        $html = $this->actingAs($admin, 'admin')->get('/admin/wares/create?type=4')->assertOk()->getContent();
        $this->assertContains('level', $this->controls($html), 'a gate registered: the field is there');
        $this->assertMatchesRegularExpression('/<select[^>]*name="level".*?<option value="1".*?<option value="3"/s', $html);
    }

    public static function kinds(): array
    {
        return array_map(fn ($t) => [$t], array_keys(self::EXPECTED));
    }

    #[DataProvider('kinds')]
    public function test_the_create_form_of_a_kind_carries_its_own_fields_only(int $type): void
    {
        $html = $this->actingAs($this->admin(), 'admin')->get("/admin/wares/create?type={$type}")->assertOk()->getContent();

        $this->assertFormCarries($type, $this->controls($html));
    }

    #[DataProvider('kinds')]
    public function test_the_edit_form_of_a_kind_carries_its_own_fields_only(int $type): void
    {
        $id = $this->ware($type);

        $html = $this->actingAs($this->admin(), 'admin')->get("/admin/wares/{$id}/edit")->assertOk()->getContent();

        $this->assertFormCarries($type, $this->controls($html));
    }

    public function test_a_new_product_with_no_kind_yet_shows_the_common_fields_only(): void
    {
        $names = $this->controls($this->actingAs($this->admin(), 'admin')->get('/admin/wares/create')->assertOk()->getContent());

        $this->assertContains('type', $names);
        $this->assertSame([], WareFormFields::groups(null), 'no kind yet: the form shows no media field until the type is picked');
    }

    public function test_a_kind_picked_on_an_old_product_re_opens_the_form_for_that_kind(): void
    {
        $id = $this->ware(5);

        $names = $this->controls($this->actingAs($this->admin(), 'admin')->get("/admin/wares/{$id}/edit?type=4")->assertOk()->getContent());

        $this->assertContains('show_img', $names);
        $this->assertNotContains('value', $names);
    }

    public function test_a_field_the_kind_does_not_own_is_not_written_even_when_posted(): void
    {
        $admin = $this->admin();

        $frame = 'QA-737-fr-' . uniqid();
        $this->actingAs($admin, 'admin')->post('/admin/wares', [
            'type' => 4, 'get_type' => 4, 'name' => $frame, 'price' => 50, 'expire' => 7, 'enable' => 'on',
            'show_img' => $this->png(), 'key' => 'injected', 'half_image_profile' => 'on',
            'value' => 'ZZ', 'id_animation' => 'glow',
        ]);
        $frameRow = DB::table('wares')->where('name', $frame)->first();
        $this->assertNotNull($frameRow, 'control: a frame with a picture saves');
        $this->assertEmpty($frameRow->key);
        $this->assertSame(0, (int) $frameRow->half_image_profile);
        $this->assertEmpty($frameRow->value);
        $this->assertEmpty($frameRow->id_animation);
    }

    public function test_changing_the_kind_of_an_old_product_is_saved(): void
    {
        $id = $this->ware(5, ['show_img' => 'a.png', 'img2' => 'a.svga', 'image_type' => 'svga']);

        $this->actingAs($this->admin(), 'admin')->put("/admin/wares/{$id}", [
            'type' => 4, 'get_type' => 4, 'name' => 'QA-737-kind', 'price' => 70, 'expire' => 7, 'enable' => 'on',
        ]);

        $this->assertSame(4, (int) DB::table('wares')->where('id', $id)->value('type'), 'the form used to write the stored kind over the chosen one');
    }

    private function privilege(int $type): void
    {
        DB::table('vip_privileges')->insert(['type' => $type, 'name' => 'QA-737-' . $type, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_vip_product_form_follows_the_same_table(): void
    {
        $this->requireFeatures('Vip');
        $admin = $this->admin();
        foreach ([4, 28, 9] as $type) {
            $this->privilege($type);
        }

        $frame = $this->controls($this->actingAs($admin, 'admin')->get('/admin/wares-vips/create?type=4')->assertOk()->getContent());
        $this->assertContains('show_img', $frame);
        $this->assertContains('img2', $frame);
        $this->assertNotContains('half_image_profile', $frame);
        $this->assertNotContains('key', $frame);

        $profile = $this->controls($this->actingAs($admin, 'admin')->get('/admin/wares-vips/create?type=28')->assertOk()->getContent());
        $this->assertContains('half_image_profile', $profile);

        $flag = $this->controls($this->actingAs($admin, 'admin')->get('/admin/wares-vips/create?type=9')->assertOk()->getContent());
        $this->assertSame([], array_values(array_intersect($flag, ['show_img', 'img2', 'image_type', 'half_image_profile', 'key'])), 'a behaviour has no picture');

        $html = $this->actingAs($admin, 'admin')->get('/admin/wares-vips/create?type=9')->getContent();
        $this->assertDoesNotMatchRegularExpression('#<select[^>]*name="get_type"#', $html);
    }

    public function test_a_vip_product_of_a_behaviour_saves_without_a_picture_and_drops_posted_media_fields(): void
    {
        $this->requireFeatures('Vip');
        $this->privilege(9);
        $name = 'QA-737-vip-' . uniqid();

        $this->actingAs($this->admin(), 'admin')->post('/admin/wares-vips', [
            'type' => 9, 'get_type' => 1, 'name' => $name, 'level' => 3, 'price' => 0, 'expire' => 7, 'key' => 'injected',
            'half_image_profile' => 'on', 'show_img' => $this->png(),
        ]);

        $row = DB::table('wares')->where('name', $name)->first();
        $this->assertNotNull($row);
        $this->assertEmpty($row->key);
        $this->assertSame(0, (int) $row->half_image_profile);
        $this->assertNotSame('1.png', $row->show_img);
        $this->assertEmpty($row->show_img ?? null);
    }

    public function test_a_vip_save_naming_a_behaviour_cannot_write_the_wearable_fields(): void
    {
        $this->requireFeatures('Vip');
        $this->privilege(28);
        $id = $this->ware(28, ['get_type' => 1, 'level' => 2, 'show_img' => 'a.png', 'img2' => 'a.svga', 'image_type' => 'svga']);

        $this->actingAs($this->admin(), 'admin')->put("/admin/wares-vips/{$id}", [
            'type' => 9, 'get_type' => 1, 'name' => 'QA-737-vx', 'level' => 2, 'price' => 0, 'expire' => 7, 'half_image_profile' => 'on',
        ]);

        $row = DB::table('wares')->where('id', $id)->first();
        $this->assertSame(9, (int) $row->type, 'control: the save went through');
        $this->assertSame(0, (int) $row->half_image_profile);
    }

    public function test_an_old_kind_still_shows_every_field_it_always_had(): void
    {
        $id = $this->ware(3);

        $names = $this->controls($this->actingAs($this->admin(), 'admin')->get("/admin/wares/{$id}/edit")->assertOk()->getContent());

        foreach (['show_img', 'img2', 'image_type1', 'half_image_profile', 'key', 'key_json'] as $field) {
            $this->assertContains($field, $names, "an old kind lost {$field}");
        }
        $this->assertNotContains('value', $names);
    }

    public function test_every_kind_of_the_store_has_an_entry_in_the_table(): void
    {
        foreach (array_diff(StoreTypes::knownTypes(), [25]) as $type) {   // 25: the special id is an add-on with its own screens
            $this->assertArrayHasKey($type, self::EXPECTED, "store kind {$type} has no inventory row");
        }
        $this->assertSame([], WareFormFields::groups(null), 'no kind yet: common fields only');
        $this->assertContains(WareFormFields::PICTURE, WareFormFields::groups(1), 'an old kind keeps the fields it always had');
        $this->assertSame([], WareFormFields::groups(9), 'a behaviour has no picture');
    }
}
