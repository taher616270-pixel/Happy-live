<?php

declare(strict_types=1);

namespace Tests\Feature\I18n;

use App\Admin\Support\PanelSlots;
use App\Support\I18n\OneTranslatedName;
use Database\Seeders\AppFeatureSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/** a feature names its app_features card or panel permission with ONE translation key; the old name + name_ar pair keeps working meanwhile */
final class OneTranslatedNameTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Lang::addLines(['onename.card' => 'One Name Card'], 'en');
        Lang::addLines(['onename.card' => 'بطاقة باسم واحد'], 'ar');
        Lang::addLines(['onename.only_en' => 'Only English'], 'en');
    }

    protected function tearDown(): void
    {
        PanelSlots::forget('app_feature.row', 'zz_one_name');
        parent::tearDown();
    }

    public function test_a_key_gives_both_columns_its_text(): void
    {
        $this->assertSame(['One Name Card', 'بطاقة باسم واحد'], OneTranslatedName::pair('onename.card'));
        $this->assertSame(['Only English', 'Only English'], OneTranslatedName::pair('onename.only_en'));
    }

    public function test_a_translation_with_empty_text_is_not_taken_as_a_name(): void
    {
        Lang::addLines(['onename.blank_ar' => ''], 'ar');
        Lang::addLines(['onename.blank_ar' => 'Blank Arabic'], 'en');
        Lang::addLines(['onename.blank_both' => ''], 'en');
        Lang::addLines(['onename.blank_both' => ''], 'ar');

        $this->assertSame(['Blank Arabic', 'Blank Arabic'], OneTranslatedName::pair('onename.blank_ar'));
        $this->assertSame(['onename.blank_both', null], OneTranslatedName::pair('onename.blank_both'));
    }

    public function test_the_old_pair_and_plain_names_are_taken_as_they_are(): void
    {
        $this->assertSame(['Lucky Feature', 'ميزة الحظ'], OneTranslatedName::pair('Lucky Feature', 'ميزة الحظ'));
        $this->assertSame(['Lucky Feature', null], OneTranslatedName::pair('Lucky Feature'));
        // looks like a key but is not one: stays as written
        $this->assertSame(['nothing.here', null], OneTranslatedName::pair('nothing.here'));
        // an explicit name_ar wins: the feature is still on the old shape
        $this->assertSame(['onename.card', 'x'], OneTranslatedName::pair('onename.card', 'x'));
    }

    public function test_the_seeder_writes_the_english_name_in_both_columns_and_never_resolves_a_key(): void
    {
        PanelSlots::register('app_feature.row', 'zz_one_name', 'zz_one_name', ['name' => 'onename.card', 'slug' => 'zz_one_name']);

        (new AppFeatureSeeder())->run();

        $row = DB::table('app_features')->where('slug', 'zz_one_name')->first();
        $this->assertNotNull($row);
        $this->assertSame('onename.card', $row->name);
        $this->assertSame('onename.card', $row->name_ar);
        $this->assertNull($row->image);
        $this->assertSame(1, (int) $row->status);
    }

    public function test_the_seeder_ignores_an_arabic_name_a_feature_still_sends(): void
    {
        PanelSlots::register('app_feature.row', 'zz_one_name', 'zz_one_name', ['name' => 'Old Shape', 'name_ar' => 'الشكل القديم', 'slug' => 'zz_one_name', 'image' => null]);

        (new AppFeatureSeeder())->run();

        $row = DB::table('app_features')->where('slug', 'zz_one_name')->first();
        $this->assertSame(['Old Shape', 'Old Shape'], [$row->name, $row->name_ar]);
    }

    public function test_a_panel_permission_with_one_name_gets_both_columns_and_the_old_pair_still_works(): void
    {
        $manifest =["contract" => "2.1", "slug" => "zzonename", "kind" => "feature", "version" => "1.0.0", "slots" => ["panel_permissions" => [
            ["key" => "zzonename.view", "name" => "onename.card", "category" => "ZZ"],
            ["key" => "zzonename.edit", "name" => "ZZ Edit", "name_ar" => "تعديل", "category" => "ZZ"],
        ]]];

        (new \App\Features\PanelSlotsApplier())->apply($manifest, "zzonename");

        $view = DB::table("admin_permissions")->where("slug", "zzonename.view")->first();
        $edit = DB::table("admin_permissions")->where("slug", "zzonename.edit")->first();
        $this->assertSame(["One Name Card", "بطاقة باسم واحد"], [$view->name, $view->name_ar]);
        $this->assertSame(["ZZ Edit", "تعديل"], [$edit->name, $edit->name_ar]);
    }
}
