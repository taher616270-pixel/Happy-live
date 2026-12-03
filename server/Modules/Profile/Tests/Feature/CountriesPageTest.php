<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Profile\Database\Seeders\WorldCountriesSeeder;
use Modules\Profile\PersonalData\Admin\Actions\DeleteCountryAction;
use Modules\Profile\PersonalData\Entities\Country;
use Modules\Profile\PersonalData\Services\CountryRemoval;
use Modules\Profile\Tests\Support\CleansUpAfterDdl;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The Countries page (admin/countries) of the profile: the list with search, add with an optional flag, and the delete that leaves the
 * people with no country, refuses a country anything else uses, and is remembered so the seeder does not bring the country back.
 * Every country the tests make carries an ISO code no real country has (ZQ, ZR, ...), so they run on a database that has the world seeded.
 */
final class CountriesPageTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use CleansUpAfterDdl;

    /** an admin holding exactly these permission slugs ('*' = everything) */
    private function admin(array $slugs = ['*']): \App\Models\Admin
    {
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'cp-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'cp', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('cp-role-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return \App\Models\Admin::find($adminId);
    }

    private function open(): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'profile'], ['name' => 'profile', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_profile');
    }

    private function country(string $iso, string $en, string $ar, ?string $flag = null): Country
    {
        return Country::create(['iso' => $iso, 'iso3' => $iso . 'X', 'e_name' => $en, 'name' => $ar, 'phone_code' => '+999', 'status' => 1, 'flag' => $flag]);
    }

    /** the delete button as the browser sends it: a POST to the panel's shared action route, as this admin */
    private function press(\App\Models\Admin $admin, Country $country): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/_handle_action_', [
                '_action' => str_replace('\\', '_', DeleteCountryAction::class),
                '_model' => str_replace('\\', '_', Country::class),
                '_key' => $country->id,
            ]);
    }

    /**
     * A feature that reads __() while it boots (Mall, registering its VIP privileges) loads the English JSON texts before the base adds the
     * JSON folders of the enabled modules, and the translator keeps that early copy: every key of Modules/*\/lang/*.json then reads as the key
     * itself. The refusals below are asserted by the words they carry, so the test starts from a translator that loads its texts afresh.
     */
    private function freshTranslator(): void
    {
        app('translator')->setLoaded([]);
    }

    /** the flag files are published to public/ by `php artisan feature:assets` (not in git): without them the flag tests have nothing to read */
    private function needsPublishedFlags(): void
    {
        if (! is_file(public_path('images/flags/eg.svg'))) {
            $this->markTestSkipped('public/images/flags is not published here: run `php artisan feature:assets`');
        }
    }

    private function removeThroughTheButton(Country $country): array
    {
        $response = $this->press($this->admin(), $country);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return (array) $response->json();
    }

    private function send(\App\Models\Admin $admin, array $row)
    {
        $this->flushHeaders();

        return $this->actingAs($admin, 'admin')->post('/admin/countries', $row + ['status' => 'on']);
    }

    private function realImage(string $name, int $kb = 5): UploadedFile
    {
        return UploadedFile::fake()->image($name, 40, 30)->size($kb);
    }

    public function test_the_list_shows_one_name_column_and_finds_a_country_by_any_of_its_names_and_the_iso(): void
    {
        $this->open();
        $this->country('ZQ', 'Qatarland', 'قطرلاند');
        $this->country('ZR', 'Other place', 'مكان تاني');
        $admin = $this->admin();
        app()->setLocale('en');

        // the list says the name once, in the reader's language
        $page = $this->actingAs($admin, 'admin')->get('/admin/countries?search=Qatarland')->assertOk();
        $page->assertSee('Qatarland')->assertSee('+999')->assertDontSee('Other place')->assertDontSee('قطرلاند');
        $this->actingAs($admin, 'admin')->get('/admin/countries?search=' . urlencode('قطرلاند'))->assertOk()->assertSee('Qatarland')->assertDontSee('Other place');
        $this->actingAs($admin, 'admin')->get('/admin/countries?search=ZR')->assertOk()->assertSee('Other place')->assertDontSee('Qatarland');
    }

    public function test_deleting_a_country_with_users_leaves_them_with_no_country_and_the_seeder_does_not_bring_it_back(): void
    {
        $this->open();
        $eg = Country::where('iso', 'EG')->first() ?? $this->country('EG', 'Egypt', 'مصر');
        $other = $this->country('ZC', 'Zcland', 'زيسي');
        $in = User::factory()->create(['country_id' => $eg->id]);
        $elsewhere = User::factory()->create(['country_id' => $other->id]);

        $this->removeThroughTheButton($eg);

        $this->assertFalse(Country::whereKey($eg->id)->exists());
        $this->assertNull(DB::table('users')->where('id', $in->id)->value('country_id'));
        $this->assertSame($other->id, (int) DB::table('users')->where('id', $elsewhere->id)->value('country_id'));
        $this->assertContains('EG', CountryRemoval::deletedIsos());

        (new WorldCountriesSeeder())->run();
        $this->assertFalse(Country::where('iso', 'EG')->exists(), 'the seeder keeps a removed country removed');
        $this->assertTrue(Country::where('iso', 'FR')->exists(), 'the rest of the world is still seeded');
    }

    public function test_a_country_another_table_uses_is_refused_and_the_message_names_it(): void
    {
        $this->open();
        $this->ddlStart();
        $table = 'zz_country_blocker_test';
        $this->ddlTable($table, function ($t) {
            $t->increments('id');
            $t->unsignedInteger('country_id');
        });
        $country = $this->country('ZD', 'Zdland', 'زيد');
        $this->ddlRow('countries', $country->id);
        $user = User::factory()->create(['country_id' => $country->id]);
        $this->ddlRow('users', $user->id);
        $this->ddlRow($table, (int) DB::table($table)->insertGetId(['country_id' => $country->id]));

        $this->freshTranslator();
        $answer = $this->removeThroughTheButton($country);

        $this->assertTrue(Country::whereKey($country->id)->exists(), 'nothing is deleted, nothing cascades');
        $this->assertSame($country->id, (int) DB::table('users')->where('id', $user->id)->value('country_id'), 'its people are left alone too');
        $this->assertSame([$table . '.country_id' => 1], CountryRemoval::blockers($country->id));
        $this->assertStringContainsString($table, json_encode($answer, JSON_UNESCAPED_UNICODE));
        $this->assertNotContains('ZD', CountryRemoval::deletedIsos());
    }

    public function test_a_country_a_foreign_key_points_at_is_refused_even_when_the_column_is_not_called_country_id(): void
    {
        $this->open();
        $this->ddlStart();
        $table = 'zz_country_fk_test';
        $this->ddlTable($table, function ($t) {
            $t->increments('id');
            $t->unsignedInteger('nation');
            $t->foreign('nation')->references('id')->on('countries');
        });
        $country = $this->country('ZF', 'Zfland', 'زيف');
        $this->ddlRow('countries', $country->id);
        $this->ddlRow($table, (int) DB::table($table)->insertGetId(['nation' => $country->id]));

        $this->assertSame([$table . '.nation' => 1], CountryRemoval::blockers($country->id));
        $this->freshTranslator();
        $answer = $this->removeThroughTheButton($country);

        $this->assertTrue(Country::whereKey($country->id)->exists());
        $this->assertStringContainsString($table . '.nation', json_encode($answer, JSON_UNESCAPED_UNICODE));
    }

    public function test_the_button_is_a_real_route_it_deletes_for_who_may_and_refuses_who_may_not(): void
    {
        $this->open();
        $country = $this->country('ZG', 'Zgland', 'زيج');

        $browseOnly = $this->admin(['browse-country']);
        $this->assertSame(403, $this->press($browseOnly, $country)->getStatusCode(), 'browse alone does not delete');
        $this->assertTrue(Country::whereKey($country->id)->exists());

        $this->assertSame(403, $this->press($this->admin(['edit-country', 'create-country']), $country)->getStatusCode());
        $this->assertTrue(Country::whereKey($country->id)->exists());

        $this->assertSame(200, $this->press($this->admin(['delete-country']), $country)->getStatusCode(), 'delete-country alone is enough');
        $this->assertFalse(Country::whereKey($country->id)->exists());

        $other = $this->country('ZH', 'Zhland', 'زيه');
        $this->assertSame(200, $this->press($this->admin(['*']), $other)->getStatusCode(), 'the administrator deletes');
        $this->assertFalse(Country::whereKey($other->id)->exists());
    }

    public function test_only_who_may_delete_countries_sees_the_button(): void
    {
        $action = new DeleteCountryAction();
        $country = $this->country('ZE', 'Zeland', 'زيإي');
        $plain = \App\Models\Admin::find(DB::table('admin_users')->insertGetId(['email' => 'np-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'np', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]));

        $this->assertFalse($action->authorize($plain, $country));
        $this->assertTrue($action->authorize($this->admin(), $country));
    }

    public function test_who_may_only_browse_sees_no_add_button_no_edit_link_and_no_row_selector(): void
    {
        $this->open();
        $country = $this->country('ZK', 'Zkland', 'زيك');

        $viewer = $this->actingAs($this->admin(['browse-country']), 'admin')->get('/admin/countries?search=Zkland')->assertOk();
        $viewer->assertSee('Zkland');
        $viewer->assertDontSee('/admin/countries/create', false);
        $viewer->assertDontSee('/admin/countries/' . $country->id . '/edit', false);
        $viewer->assertDontSee('grid-row-checkbox', false);
        $viewer->assertDontSee('grid-select-all', false);

        $manager = $this->actingAs($this->admin(['*']), 'admin')->get('/admin/countries?search=Zkland')->assertOk();
        $manager->assertSee('/admin/countries/create', false);
        $manager->assertSee('/admin/countries/' . $country->id . '/edit', false);
        $manager->assertDontSee('grid-row-checkbox', false, 'the batch delete is off for everyone: it sends a delete the route does not take');
    }

    public function test_adding_a_country_without_a_flag_takes_the_bundled_flag_of_its_iso_and_is_no_longer_removed(): void
    {
        $this->needsPublishedFlags();
        $this->open();
        $eg = Country::where('iso', 'EG')->first() ?? $this->country('EG', 'Egypt', 'مصر');
        $this->removeThroughTheButton($eg);
        $this->assertContains('EG', CountryRemoval::deletedIsos());
        $admin = $this->admin();

        $this->flushHeaders()->actingAs($admin, 'admin')->post('/admin/countries', ['name' => 'Egypt', 'iso' => 'eg', 'iso3' => 'egy', 'phone_code' => '+20', 'status' => 'on', '_token' => csrf_token()])->assertRedirect();

        $added = Country::where('iso', 'EG')->firstOrFail();
        $this->assertSame('images/flags/eg.svg', $added->flag, 'no upload: the flag of the ISO code');
        $this->assertSame('EGY', $added->iso3);
        $this->assertNotContains('EG', CountryRemoval::deletedIsos(), 'added again by hand, so it is not a removed country any more');
    }

    public function test_deleting_a_country_leaves_the_shared_bundled_flag_file_where_it_is(): void
    {
        $this->needsPublishedFlags();
        $this->open();
        $country = $this->country('ZP', 'Zpland', 'زيب', 'images/flags/eg.svg');

        $this->removeThroughTheButton($country);

        $this->assertFileExists(public_path('images/flags/eg.svg'));
    }

    public function test_a_flag_of_a_real_png_or_jpg_is_taken(): void
    {
        $this->open();
        Storage::fake('admin');
        $admin = $this->admin();

        foreach (['ZT' => 'a.png', 'ZB' => 'b.jpg'] as $iso => $name) {
            $this->send($admin, ['name' => 'Flag ' . $iso, 'iso' => $iso, 'phone_code' => '+1', 'flag' => $this->realImage($name)])->assertSessionHasNoErrors();
            $flag = (string) Country::where('iso', $iso)->value('flag');
            $this->assertNotSame('', $flag, "{$name} was refused");
            Storage::disk('admin')->assertExists($flag);
        }
    }

    public function test_a_gif_a_real_svg_and_a_picture_over_512_kb_are_refused(): void
    {
        $this->open();
        Storage::fake('admin');
        $admin = $this->admin();
        $svg = tempnam(sys_get_temp_dir(), 'flg');
        file_put_contents($svg, '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/><script>alert(1)</script></svg>');
        $svgReal = new UploadedFile($svg, 'f.svg', 'image/svg+xml', null, true);
        // the same bytes under a name that claims to be a png: the content decides, not the name
        $svgAsPng = new UploadedFile($svg, 'f.png', 'image/png', null, true);

        $cases = [
            'ZI' => $this->realImage('f.gif'),
            'ZJ' => $svgReal,
            'ZL' => $svgAsPng,
            'ZV' => $this->realImage('big.png', 600),
        ];
        foreach ($cases as $iso => $file) {
            $this->send($admin, ['name' => 'Refused ' . $iso, 'iso' => $iso, 'phone_code' => '+1', 'flag' => $file])->assertSessionHasErrors('flag');
            $this->assertFalse(Country::where('iso', $iso)->exists(), "{$iso}: the country was added with a refused flag");
        }
        $this->assertSame([], Storage::disk('admin')->allFiles(), 'a refused flag leaves no file');
        @unlink($svg);
    }

    public function test_a_new_flag_over_a_bundled_one_leaves_the_bundled_file_but_replaces_an_uploaded_one(): void
    {
        $this->open();
        Storage::fake('admin');
        $admin = $this->admin();
        $bundled = 'images/flags/zq.svg';
        Storage::disk('admin')->put($bundled, '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $uploaded = 'images/country_flag_old.png';
        Storage::disk('admin')->put($uploaded, 'old');
        $withBundled = $this->country('ZN', 'Znland', 'زين', $bundled);
        $withUpload = $this->country('ZO', 'Zoland', 'زيو', $uploaded);

        foreach ([[$withBundled, 'ZN', 'Znland'], [$withUpload, 'ZO', 'Zoland']] as [$country, $iso, $en]) {
            $this->flushHeaders()->actingAs($admin, 'admin')
                ->put('/admin/countries/' . $country->id, ['name' => $en, 'iso' => $iso, 'phone_code' => '+1', 'status' => 'on', 'flag' => $this->realImage('n.png')])
                ->assertSessionHasNoErrors();
        }

        $this->assertNotSame($bundled, Country::whereKey($withBundled->id)->value('flag'), 'the new picture is the flag');
        Storage::disk('admin')->assertExists($bundled);
        $this->assertNotSame($uploaded, Country::whereKey($withUpload->id)->value('flag'));
        Storage::disk('admin')->assertMissing($uploaded);
    }

    public function test_the_table_has_unique_iso_codes(): void
    {
        $unique = collect(DB::select('SHOW INDEX FROM countries WHERE Non_unique = 0'))->pluck('Column_name')->all();

        $this->assertContains('iso', $unique);
        $this->assertContains('iso3', $unique);
    }

    public function test_a_country_without_an_iso_code_or_with_a_wrong_sized_one_is_refused(): void
    {
        $this->open();
        $admin = $this->admin();
        $before = Country::count();

        $this->send($admin, ['name' => 'No Iso', 'iso' => '', 'phone_code' => '+1'])->assertSessionHasErrors('iso');
        $this->send($admin, ['name' => 'Short Iso', 'iso' => 'X', 'phone_code' => '+1'])->assertSessionHasErrors('iso');
        $this->send($admin, ['name' => 'Long Iso', 'iso' => 'XYZ', 'phone_code' => '+1'])->assertSessionHasErrors('iso');

        $this->assertSame($before, Country::count());
    }

    public function test_a_taken_iso_code_or_name_is_refused_in_any_letter_case(): void
    {
        $this->open();
        $admin = $this->admin();
        $this->send($admin, ['name' => 'Zedland', 'iso' => 'zy', 'phone_code' => '+1']);
        $this->assertSame(1, Country::whereRaw('BINARY iso = ?', ['ZY'])->count(), 'the first one is added, its ISO code upper-cased (compared byte by byte: the column ignores case)');
        $before = Country::count();

        $this->send($admin, ['name' => 'Other Name', 'iso' => 'zy', 'phone_code' => '+1'])->assertSessionHasErrors('iso');
        $this->send($admin, ['name' => 'Another Name', 'iso' => 'ZY', 'phone_code' => '+1'])->assertSessionHasErrors('iso');
        $this->send($admin, ['name' => 'ZEDLAND', 'iso' => 'ZU', 'phone_code' => '+1'])->assertSessionHasErrors('name');
        $this->send($admin, ['name' => ' zedland ', 'iso' => 'ZU', 'phone_code' => '+1'])->assertSessionHasErrors('name');

        $this->assertSame($before, Country::count(), 'a duplicate got in');
    }
}
