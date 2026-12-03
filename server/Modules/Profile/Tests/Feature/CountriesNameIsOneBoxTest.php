<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Models\Language;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Profile\PersonalData\Contracts\CountryCatalog;
use Modules\Profile\PersonalData\Entities\Country;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner rule (2026-11-13): a country has ONE name box in the panel (the default language's); the other languages are the translation system's,
 * and the API says the name in the reader's language with the fallback. `e_name` stays in the answers (same text as `name`) for the apps that
 * still read it.
 */
final class CountriesNameIsOneBoxTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function defaultIs(string $code): void
    {
        DB::table('languages')->delete();
        foreach (['en', 'ar', 'tr'] as $c) {
            DB::table('languages')->insert([
                'code' => $c, 'name' => $c, 'native_name' => $c, 'direction' => $c === 'ar' ? 'RTL' : 'LTR',
                'is_enabled' => 1, 'is_default' => $c === $code ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Language::flushRegistry();
    }

    private function admin(): \App\Models\Admin
    {
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'ob-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'ob', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('ob-role-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->where('slug', '*')->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['name' => '*', 'slug' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        return \App\Models\Admin::find($adminId);
    }

    private function open(): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'profile'], ['name' => 'profile', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_profile');
        $this->flushHeaders();
    }

    private function country(): Country
    {
        return Country::create([
            'iso' => 'ZQ', 'iso3' => 'ZQX', 'name' => 'زدلاند', 'e_name' => 'Zedland', 'phone_code' => '+1', 'status' => 1,
            'translations' => ['ar' => 'زدلاند', 'en' => 'Zedland', 'tr' => 'Zedlandya'],
        ]);
    }

    public function test_the_form_has_one_name_box_and_no_language_in_its_labels(): void
    {
        $this->open();
        $this->defaultIs('en');
        $country = $this->country();
        $admin = $this->admin();

        foreach (['/admin/countries/create', '/admin/countries/' . $country->id . '/edit'] as $url) {
            $html = $this->actingAs($admin, 'admin')->get($url)->assertOk()->getContent();
            $this->assertSame(1, preg_match_all('/name="name"/', $html), $url . ': one name box');
            $this->assertStringNotContainsString('name="e_name"', $html, $url);
            $this->assertStringNotContainsString('(Arabic)', $html, $url);
            $this->assertStringNotContainsString('(English)', $html, $url);
        }
    }

    public function test_the_edit_form_shows_the_default_languages_name_not_the_arabic_column(): void
    {
        $this->open();
        $this->defaultIs('en');
        $country = $this->country();

        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/countries/' . $country->id . '/edit')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/name="name"[^>]*value="Zedland"/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="name"[^>]*value="زدلاند"/u', $html);
    }

    public function test_the_list_has_one_name_column(): void
    {
        $this->open();
        $this->defaultIs('en');
        $this->country();
        app()->setLocale('en');

        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/countries?search=Zedland')->assertOk()->getContent();

        $this->assertStringContainsString('Zedland', $html);
        $this->assertStringNotContainsString('column-e_name', $html);
        $this->assertStringNotContainsString('(Arabic)', $html);
    }

    public function test_a_name_typed_in_the_one_box_is_the_default_languages_entry_and_keeps_the_other_languages(): void
    {
        $this->open();
        $this->defaultIs('en');

        $this->actingAs($this->admin(), 'admin')->post('/admin/countries', ['name' => 'Newland', 'iso' => 'zq', 'iso3' => 'zqx', 'phone_code' => '+1', 'status' => 'on'])->assertSessionHasNoErrors();

        $row = Country::whereRaw('BINARY iso = ?', ['ZQ'])->firstOrFail();
        $this->assertSame('Newland', $row->translations['en']);
        $this->assertNotSame('', trim((string) $row->name), 'the old Arabic column is never left empty');

        $this->flushHeaders();
        $this->actingAs($this->admin(), 'admin')->put('/admin/countries/' . $row->id, ['name' => 'Newland Two', 'iso' => 'ZQ', 'iso3' => 'ZQX', 'phone_code' => '+1', 'status' => 'on'])->assertSessionHasNoErrors();
        $this->assertSame('Newland Two', Country::findOrFail($row->id)->translations['en']);
        $this->assertSame('Newland Two', DB::table('countries')->where('id', $row->id)->value('e_name'), 'the old English column follows the box');
    }

    public function test_with_a_third_language_as_the_default_the_name_goes_to_its_entry_and_the_old_columns_stay(): void
    {
        $this->open();
        $this->defaultIs('tr');
        $country = $this->country();

        $this->actingAs($this->admin(), 'admin')->put('/admin/countries/' . $country->id, ['name' => 'Zedlandya Yeni', 'iso' => 'ZQ', 'iso3' => 'ZQX', 'phone_code' => '+1', 'status' => 'on'])->assertSessionHasNoErrors();

        $row = DB::table('countries')->where('id', $country->id)->first();
        $this->assertSame('Zedlandya Yeni', json_decode($row->translations, true)['tr']);
        $this->assertSame('Zedland', $row->e_name);
        $this->assertSame('زدلاند', $row->name);
    }

    public function test_the_api_says_one_name_in_the_readers_language_with_the_fallback_and_keeps_the_old_key(): void
    {
        $this->defaultIs('en');
        $country = $this->country();

        app()->setLocale('tr');
        $api = $country->toApiArray();
        $this->assertSame('Zedlandya', $api['name']);
        $this->assertSame('Zedlandya', $api['e_name'], 'the old key says the same text');

        app()->setLocale('ar');
        $this->assertSame('زدلاند', $country->toApiArray()['name']);

        // a language with no entry falls back to the default language's name
        $country->translations = ['en' => 'Zedland'];
        app()->setLocale('tr');
        $this->assertSame('Zedland', app(CountryCatalog::class)->nameOf($country));
        $this->assertSame('Zedland', $country->toApiArray()['name']);
    }

    public function test_the_model_answers_the_old_english_name_with_the_readers_language(): void
    {
        $this->defaultIs('en');
        $country = $this->country();

        app()->setLocale('tr');
        $this->assertSame('Zedlandya', Country::query()->find($country->id)->e_name);
        $this->assertSame('Zedland', DB::table('countries')->where('id', $country->id)->value('e_name'), 'the stored column is the old English copy');
    }

    public function test_the_country_search_answers_one_name_where_it_answered_arabic_dash_english(): void
    {
        $this->defaultIs('en');
        $country = $this->country();
        app()->setLocale('en');

        $rows = app(\Modules\Profile\PersonalData\Repositories\CountryRepository::class)->searchCountry('Zedlandya', 1, 10, null);

        $row = collect($rows->items())->firstWhere('id', $country->id);
        $this->assertNotNull($row, 'found by the Turkish name');
        $this->assertSame('Zedland', $row->name);
        $this->assertStringNotContainsString(' - ', $row->name);
    }

    public function test_a_write_to_an_old_column_is_still_an_edit_of_its_language(): void
    {
        $this->defaultIs('en');
        $country = $this->country();

        $country->update(['name' => 'زدلاند الجديدة']);

        $this->assertSame('زدلاند الجديدة', $country->fresh()->translations['ar']);
        $this->assertSame('Zedland', $country->fresh()->translations['en']);
    }
}
