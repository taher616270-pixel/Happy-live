<?php

namespace Modules\Profile\Tests\Feature\PersonalData;

use Modules\Profile\PersonalData\Contracts\CountryCatalog;
use Modules\Profile\PersonalData\Entities\Country;
use App\Models\User;
use Modules\Profile\Database\Seeders\WorldCountriesSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The feature carries every country in one catalogue: name in every language of the server, flag, dial code. The user picks theirs after
 * signing up (pre-selected from the phone, else the device region) and can change it from the profile.
 */
class OneCountryCatalogueTest extends TestCase
{
    use DatabaseTransactions;

    private function seedWorld(): void
    {
        (new WorldCountriesSeeder())->run();
    }

    public function test_the_seeder_fills_the_world_with_names_in_all_ten_languages_and_a_shipped_flag(): void
    {
        $this->seedWorld();

        $this->assertGreaterThan(240, Country::count());
        $eg = Country::where('iso', 'EG')->firstOrFail();
        foreach (Country::NAME_LOCALES as $locale) { $this->assertArrayHasKey($locale, $eg->translations, $locale); }
        $this->assertCount(20, Country::NAME_LOCALES);
        $this->assertSame('Egypt', $eg->translations['en']);
        $this->assertSame('مصر', $eg->translations['ar']);
        $this->assertSame('Mısır', $eg->translations['tr']);
        $this->assertFileExists(public_path($eg->flag));
        $this->assertSame('+20', $eg->phone_code);
    }

    public function test_reseeding_keeps_ids_and_does_not_re_enable_a_country_the_owner_closed(): void
    {
        $this->seedWorld();
        $eg = Country::where('iso', 'EG')->firstOrFail();
        $eg->update(['status' => 0]);
        $before = Country::count();

        $this->seedWorld();

        $this->assertSame($before, Country::count());
        $this->assertSame($eg->id, Country::where('iso', 'EG')->value('id'));
        $this->assertSame(0, (int) Country::where('iso', 'EG')->value('status'));
    }

    public function test_the_catalogue_names_a_country_in_the_asked_language_and_finds_it_by_phone_longest_prefix_first(): void
    {
        $this->seedWorld();
        $catalog = app(CountryCatalog::class);

        $this->assertSame('Egito', $catalog->nameOf($catalog->findByIso('EG'), 'pt'));
        $this->assertSame('EG', $catalog->findByPhone('+20 100 123 4567')->iso);
        $this->assertSame('SA', $catalog->findByPhone('966501234567')->iso);
        $this->assertNull($catalog->findByPhone('abc'));
        $this->assertNull($catalog->findByIso('ZZ'));
    }

    public function test_me_country_suggests_from_the_phone_then_the_ip_never_the_device_region_and_stores_nothing_until_the_user_picks(): void
    {
        $this->seedWorld();
        // the phone is the phone sign-in's column: without it the device region is the only way
        $hasPhone = \Illuminate\Support\Facades\Schema::hasColumn('users', 'phone');
        $user = User::factory()->create(['country_id' => null] + ($hasPhone ? ['phone' => '201001234567'] : []));
        Sanctum::actingAs($user);

        config(['profile.country.trust_country_header' => true, 'profile.country.cdn_ranges' => ['127.0.0.1', '::1']]);
        $ip = ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_CF_IPCOUNTRY' => 'TR'];
        $r = $this->withServerVariables($ip)->getJson('/api/me/country?region=US')->assertOk()->json('data');
        $this->assertNull($r['country']);
        $this->assertSame($hasPhone ? 'EG' : 'TR', $r['suggested']['iso'], 'the phone wins over the IP');
        $this->assertNull($user->fresh()->country_id, 'a suggestion is never stored');

        $hasPhone && $user->forceFill(['phone' => null])->save();
        $this->assertSame('TR', $this->withServerVariables($ip)->getJson('/api/me/country?region=us')->json('data.suggested.iso'), 'the device region is not used');
    }

    public function test_my_data_names_the_users_country_in_the_request_language(): void
    {
        $this->seedWorld();
        // the request language is read from the languages table: a fresh database has none
        foreach (['ar' => 'RTL', 'tr' => 'LTR'] as $code => $direction) {
            \App\Models\Language::query()->updateOrCreate(['code' => $code], ['name' => $code, 'direction' => $direction, 'is_enabled' => 1]);
        }
        \App\Models\Language::flushRegistry();
        $eg = Country::where('iso', 'EG')->firstOrFail();
        $user = User::factory()->create(['country_id' => $eg->id]);
        Sanctum::actingAs($user);

        $ar = $this->withHeader('X-localization', 'ar')->getJson('/api/my-data')->assertOk()->json('data');
        $this->assertSame('مصر', $ar['country']['name']);
        $this->assertSame('مصر', $ar['country_name']);

        $tr = $this->withHeader('X-localization', 'tr')->getJson('/api/my-data')->json('data');
        $this->assertSame('Mısır', $tr['country']['name'], 'a language that is neither Arabic nor English reads its own name');
    }

    public function test_the_catalogue_carries_every_language_the_server_ships_and_a_panel_edit_of_the_name_reaches_it(): void
    {
        $this->seedWorld();
        $eg = Country::where('iso', 'EG')->firstOrFail();

        foreach (['ja', 'ko', 'zh-CN', 'zh-TW', 'pt-BR', 'he', 'uk'] as $locale) {
            $this->assertArrayHasKey($locale, $eg->translations, $locale);
        }

        $eg->update(['name' => 'جمهورية مصر', 'e_name' => 'Arab Republic of Egypt']);
        $fresh = $eg->fresh();
        $this->assertSame('جمهورية مصر', $fresh->translations['ar']);
        $this->assertSame('Arab Republic of Egypt', app(CountryCatalog::class)->nameOf($fresh, 'en'));
        $this->assertSame('Mısır', $fresh->translations['tr'], 'the other languages are left alone');
    }

    public function test_the_user_picks_and_changes_their_country_and_only_an_enabled_one(): void
    {
        $this->seedWorld();
        $user = User::factory()->create(['country_id' => null]);
        Sanctum::actingAs($user);
        $sa = Country::where('iso', 'SA')->firstOrFail();
        $tr = Country::where('iso', 'TR')->firstOrFail();

        $this->putJson('/api/me/country', ['country_id' => $sa->id])->assertOk();
        $this->assertSame($sa->id, (int) $user->fresh()->country_id);
        $this->assertSame('SA', $this->getJson('/api/me/country')->json('data.country.iso'));
        $this->assertNull($this->getJson('/api/me/country')->json('data.suggested'));

        $this->putJson('/api/me/country', ['country_id' => $tr->id])->assertOk();
        $this->assertSame($tr->id, (int) $user->fresh()->country_id);

        $tr->update(['status' => 0]);
        $this->putJson('/api/me/country', ['country_id' => $tr->id])->assertStatus(422);
        $this->putJson('/api/me/country', ['country_id' => 99999999])->assertStatus(422);
    }
}
