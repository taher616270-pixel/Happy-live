<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Models\Language;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Profile\PersonalData\Entities\Country;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner rule (2026-11-13): the Countries form has ONE name box, the DEFAULT language's, and refuses to save when it is empty; the other languages come from the translation page.
 */
final class CountriesNamesFollowDefaultLanguageTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function defaultIs(string $code): void
    {
        DB::table('languages')->delete();
        foreach (['en', 'ar'] as $c) {
            DB::table('languages')->insert([
                'code' => $c, 'name' => $c, 'native_name' => $c, 'direction' => 'LTR',
                'is_enabled' => 1, 'is_default' => $c === $code ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Language::flushRegistry();
    }

    private function admin(): \App\Models\Admin
    {
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'dl-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'dl', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('dl-role-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->where('slug', '*')->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['name' => '*', 'slug' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        return \App\Models\Admin::find($adminId);
    }

    private function send(array $row)
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'profile'], ['name' => 'profile', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_profile');
        $this->flushHeaders();

        return $this->actingAs($this->admin(), 'admin')->post('/admin/countries', $row + ['iso' => 'ZQ', 'phone_code' => '+1', 'status' => 'on']);
    }

    public function test_the_one_name_box_is_the_default_languages_and_saves(): void
    {
        $this->defaultIs('ar');

        $this->send(['name' => 'زدلاند'])->assertSessionHasNoErrors();

        $country = Country::whereRaw('BINARY iso = ?', ['ZQ'])->firstOrFail();
        $this->assertSame('زدلاند', $country->translations['ar']);
        $this->assertSame('زدلاند', $country->name);
    }

    public function test_the_one_name_box_left_empty_is_refused_in_any_default_language(): void
    {
        foreach (['ar', 'en'] as $default) {
            $this->defaultIs($default);

            $this->send(['name' => ''])->assertSessionHasErrors('name');
        }

        $this->assertSame(0, Country::whereRaw('BINARY iso = ?', ['ZQ'])->count());
    }

    public function test_with_english_as_the_default_the_one_box_is_the_english_name_and_the_arabic_one_stays(): void
    {
        $this->defaultIs('en');
        $country = Country::create(['iso' => 'ZQ', 'iso3' => 'ZQX', 'name' => 'زدلاند', 'e_name' => 'Zedland', 'phone_code' => '+1', 'status' => 1]);

        $this->flushHeaders();
        $this->actingAs($this->admin(), 'admin')->put('/admin/countries/' . $country->id, ['name' => 'Zedland Two', 'iso' => 'ZQ', 'phone_code' => '+1', 'status' => 'on'])->assertSessionHasNoErrors();

        $country->refresh();
        $this->assertSame('Zedland Two', $country->translations['en']);
        $this->assertSame('Zedland Two', $country->getAttributes()['e_name'], 'the old English column follows its language');
        $this->assertSame('زدلاند', $country->name, 'the Arabic name is not the box: it is untouched');
        $this->assertSame('زدلاند', $country->translations['ar']);
    }
}
