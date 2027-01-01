<?php

namespace Modules\Vip\Tests\Feature\Privileges;

use App\Admin\Support\PanelSlots;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * appgo-test, uploading the new privilege pictures from the level-privilege form: (1) the rows made for kinds a feature registered by name only
 * had a title NULL, and the form requires it, so no picture could be saved; (2) the type select listed only the kinds the store knows
 * as wares, so a switch kind (29) posted no type; (3) /vips/list sent the rows of kinds nobody registers (their feature is not installed).
 */
class PrivilegeRowsAreEditableAndOnlyRegisteredTest extends RegressionTestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const NAMED_ONLY = [241, 242];

    protected function tearDown(): void
    {
        foreach ([...self::NAMED_ONLY, 243, 244] as $kind) {
            PanelSlots::forget(PrivilegeKinds::PLACE, (string) $kind);
        }
        parent::tearDown();
    }

    private function registerNamedOnly(int $kind, string $mode = 'switch'): void
    {
        PanelSlots::forget(PrivilegeKinds::PLACE, (string) $kind);
        PrivilegeKinds::register($kind, 'qa', ['mode' => $mode, 'name' => 'vip::feature.privilege_icon']);
    }

    public function test_a_row_made_for_a_kind_registered_by_name_only_carries_one_title_in_the_default_language(): void
    {
        $this->setDefaultLanguage('en');
        $this->registerNamedOnly(241);
        PrivilegeKinds::sync();

        $row = DB::table('vip_privileges')->where('type', 241)->first();
        $this->assertSame('VIP icon', $row->title);
        $this->assertSame('VIP icon', $row->name);
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('vip_privileges', 'en_title'), 'no second language column');
        $this->assertSame('أيقونة VIP', $this->translation($row->id, 'name', 'ar'), "the same key in Arabic is the Arabic translation");
    }

    private function translation(int $id, string $field, string $language): ?string
    {
        return DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.key_hash', \App\Support\I18n\ContentKeys::hash('vip_privileges', $id, $field))->where('v.language_code', $language)->value('v.text');
    }

    public function test_a_row_already_made_with_no_title_gets_one_and_a_title_an_admin_wrote_is_kept(): void
    {
        $this->setDefaultLanguage('ar');
        $this->registerNamedOnly(241);
        $this->registerNamedOnly(242);
        $now = ['created_at' => now(), 'updated_at' => now()];
        DB::table('vip_privileges')->insert(['type' => 241, 'name' => 'n', 'title' => ''] + $now);
        DB::table('vip_privileges')->insert(['type' => 242, 'name' => 'n', 'title' => 'mine'] + $now);

        PrivilegeKinds::sync();

        $blank = DB::table('vip_privileges')->where('type', 241)->first();
        $this->assertSame('أيقونة VIP', $blank->title);
        $kept = DB::table('vip_privileges')->where('type', 242)->first();
        $this->assertSame('mine', $kept->title);
    }

    public function test_the_edit_form_of_a_switch_kind_offers_its_type(): void
    {
        $this->registerNamedOnly(243);
        $id = DB::table('vip_privileges')->insertGetId(['type' => 243, 'name' => 'n', 'title' => 't', 'img1' => 'a.png', 'img2' => 'b.png', 'created_at' => now(), 'updated_at' => now()]);
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-priv-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-PRIV', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->app['auth']->forgetGuards();

        $html = $this->actingAs(Admin::findOrFail($adminId), 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get("/admin/vip_privilege/{$id}/edit")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<option value="243"/', $html);
    }

    public function test_the_list_the_app_gets_has_only_the_kinds_an_installed_feature_registered(): void
    {
        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        Sanctum::actingAs($this->makeUser());
        $this->registerNamedOnly(243);
        PanelSlots::forget(PrivilegeKinds::PLACE, '244');
        $now = ['created_at' => now(), 'updated_at' => now()];
        $mine = DB::table('vip_privileges')->insertGetId(['type' => 243, 'name' => 'n', 'title' => 't'] + $now);
        $orphan = DB::table('vip_privileges')->insertGetId(['type' => 244, 'name' => 'gone', 'title' => 't'] + $now);
        DB::table('o_vips')->insert(['name' => 'QA-ROWS', 'level' => ((int) DB::table('o_vips')->max('level')) + 1, 'price' => 1, 'expire' => 30, 'img' => 'qa.png'] + $now);

        $levels = $this->getJson('/api/vips/list')->assertOk()->json('data');
        $this->assertNotEmpty($levels);
        $ids = collect($levels)->flatMap(fn ($l) => collect($l['privilegs'])->pluck('id'))->unique()->map(fn ($i) => (int) $i)->all();

        $this->assertContains($mine, $ids);
        $this->assertNotContains($orphan, $ids);
    }

    private function setDefaultLanguage(string $code): void
    {
        foreach (['ar', 'en'] as $c) {
            if (! DB::table('languages')->where('code', $c)->exists()) {
                DB::table('languages')->insert(['code' => $c, 'name' => $c, 'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', $code)->update(['is_enabled' => 1, 'is_default' => 1]);
        \App\Models\Language::flushRegistry();
    }

    /** the form's PUT as the browser sends it: the row keeps its pictures, the name fields are what the admin typed */
    private function saveForm(array $fields): \Illuminate\Testing\TestResponse
    {
        $this->registerNamedOnly(243);
        $id = DB::table('vip_privileges')->insertGetId(['type' => 243, 'name' => 'old', 'title' => 'old', 'img1' => 'a.png', 'img2' => 'b.png', 'created_at' => now(), 'updated_at' => now()]);
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-priv-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-PRIV', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->app['auth']->forgetGuards();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->saved = $id;

        return $this->actingAs(Admin::findOrFail($adminId), 'admin')->put("/admin/vip_privilege/{$id}", ['type' => 243] + $fields, ['X-Requested-With' => 'XMLHttpRequest']);
    }

    private int $saved = 0;

    public function test_with_english_as_the_default_language_one_name_and_one_title_are_required_and_land_in_the_one_column(): void
    {
        $this->setDefaultLanguage('en');

        $this->saveForm(['name' => '', 'title' => ''])->assertSessionHasErrors(['name']);
        $this->saveForm(['name' => '', 'title' => ''])->assertSessionDoesntHaveErrors(['title']);
        $this->assertSame('old', DB::table('vip_privileges')->where('id', $this->saved)->value('name'));

        // only the two single fields are posted: no second "English" field exists
        $this->saveForm(['name' => 'Chat bubble', 'title' => 'Chat bubble title'])->assertSessionHasNoErrors();
        $row = DB::table('vip_privileges')->where('id', $this->saved)->first();
        $this->assertSame(['Chat bubble', 'Chat bubble title'], [$row->name, $row->title]);
        $this->assertSame('Chat bubble', DB::table('translation_keys')->where('key_hash', \App\Support\I18n\ContentKeys::hash('vip_privileges', $this->saved, 'name'))->value('source_text'), 'the key the other languages are translated against is written in the same save');
    }

    public function test_with_arabic_as_the_default_language_one_name_and_one_title_are_required_and_land_in_the_own_column(): void
    {
        $this->setDefaultLanguage('ar');

        $this->saveForm(['name' => 'x', 'title' => 'y'])->assertSessionHasNoErrors();
        $row = DB::table('vip_privileges')->where('id', $this->saved)->first();
        $this->assertSame(['x', 'y'], [$row->name, $row->title]);

        $this->saveForm(['name' => '', 'title' => ''])->assertSessionHasErrors(['name']);
        $this->saveForm(['name' => '', 'title' => ''])->assertSessionDoesntHaveErrors(['title']);
        $this->saveForm(['name' => 'only a name', 'title' => ''])->assertSessionHasNoErrors();
    }

    public function test_the_form_has_no_field_of_a_second_language(): void
    {
        $this->setDefaultLanguage('ar');
        $this->saveForm(['name' => 'first', 'title' => 'first title'])->assertSessionHasNoErrors();
        $html = $this->get("/admin/vip_privilege/{$this->saved}/edit", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();

        $this->assertStringContainsString('name="name"', $html);
        $this->assertStringNotContainsString('en_name', $html);
        $this->assertStringNotContainsString('en_title', $html);
    }

    /** the same PUT as saveForm, on a row that already exists */
    private function saveFormOf(int $id, array $fields): \Illuminate\Testing\TestResponse
    {
        return $this->put("/admin/vip_privilege/{$id}", ['type' => 243] + $fields, ['X-Requested-With' => 'XMLHttpRequest']);
    }

    public function test_a_missing_picture_is_refused_with_a_message_that_names_it(): void
    {
        $this->setDefaultLanguage('ar');
        $this->registerNamedOnly(244);
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-priv-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-PRIV', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->app['auth']->forgetGuards();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $response = $this->actingAs(Admin::findOrFail($adminId), 'admin')
            ->post('/admin/vip_privilege', ['type' => 244, 'name' => 'اسم', 'title' => 'عنوان'], ['X-Requested-With' => 'XMLHttpRequest']);

        $this->assertFalse($response->json('status'));
        $this->assertContains(__('the active image is required'), $response->json('validation.img1'));
        $this->assertContains(__('the inactive image is required'), $response->json('validation.img2'));
        $this->assertSame(0, DB::table('vip_privileges')->where('type', 244)->count(), 'nothing is saved without the two pictures');
    }

    public function test_the_deploy_time_migration_does_nothing_and_the_first_read_does_the_fill(): void
    {
        $this->setDefaultLanguage('ar');
        $this->registerNamedOnly(241);
        DB::table('vip_privileges')->insert(['type' => 241, 'name' => 'n', 'title' => null, 'created_at' => now(), 'updated_at' => now()]);

        (require dirname(__DIR__, 3) . '/Database/Migrations/2026_11_06_100000_fill_blank_privilege_row_titles.php')->up();
        $row = DB::table('vip_privileges')->where('type', 241)->first();
        $this->assertNull($row->title, 'a migration cannot name the kinds the features register at boot');

        PrivilegeKinds::query()->get();
        $row = DB::table('vip_privileges')->where('type', 241)->first();
        $this->assertSame('أيقونة VIP', $row->title);
    }

    public function test_a_type_name_nobody_translated_is_never_shown_as_its_key(): void
    {
        if (! \App\Support\FeatureCalls::has('vip_wares.type_label')) {
            $this->markTestSkipped('needs the store: it answers the name of a type');
        }
        // the store answers with the key of a translation nobody wrote (what it did for a kind named by its key): the stored name is shown instead
        \App\Support\FeatureCalls::register('vip_wares.type_label', 'mall', fn ($type, $fallback = null): string => 'ware_type_77');

        $this->assertSame('Stored name', app(\Modules\Vip\Contracts\VipWares::class)->typeLabel(77, 'Stored name'));
        $this->assertSame('', app(\Modules\Vip\Contracts\VipWares::class)->typeLabel(77));
    }
}
