<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Profile\Database\Seeders\WorldCountriesSeeder;
use Modules\Profile\PersonalData\Entities\Country;
use Modules\Profile\Tests\Support\CleansUpAfterDdl;
use Tests\TestCase;

/**
 * 2026_11_02_100000_remove_israel_from_the_countries + the seeder: a fresh server never gets Israel, an existing one loses the row, and
 * the people who lived in it have no country (NULL) so they choose again. Another country and its people are not touched.
 */
final class RemoveIsraelMigrationTest extends TestCase
{
    use DatabaseTransactions;
    use CleansUpAfterDdl;

    private function migration(): object
    {
        return require base_path('Modules/Profile/Database/Migrations/2026_11_02_100000_remove_israel_from_the_countries.php');
    }

    public function test_the_seeder_does_not_carry_israel_nor_its_flag_or_name(): void
    {
        (new WorldCountriesSeeder())->run();

        $this->assertSame(0, Country::where('iso', 'IL')->orWhere('iso3', 'ISR')->count());
        $this->assertFileDoesNotExist(base_path('Modules/Profile/Resources/public/images/flags/il.svg'));
        foreach (['ar', 'en'] as $lang) {
            $this->assertArrayNotHasKey('countries.Israel', json_decode((string) file_get_contents(base_path("Modules/Profile/Resources/lang/{$lang}.json")), true));
        }
    }

    public function test_an_existing_server_loses_the_row_and_its_people_get_no_country(): void
    {
        $il = Country::create(['iso' => 'IL', 'iso3' => 'ISR', 'e_name' => 'Israel', 'name' => 'X', 'phone_code' => '+972', 'status' => 1]);
        $eg = Country::create(['iso' => 'ZZ', 'iso3' => 'ZZZ', 'e_name' => 'Zedland', 'name' => 'Z', 'phone_code' => '+999', 'status' => 1]);
        $in = User::factory()->create(['country_id' => $il->id]);
        $other = User::factory()->create(['country_id' => $eg->id]);

        $this->migration()->up();

        $this->assertFalse(Country::whereKey($il->id)->exists());
        $this->assertNull(DB::table('users')->where('id', $in->id)->value('country_id'));
        $this->assertSame($eg->id, (int) DB::table('users')->where('id', $other->id)->value('country_id'));
        $this->assertTrue(Country::whereKey($eg->id)->exists());

        $this->migration()->up();
        $this->assertTrue(Country::whereKey($eg->id)->exists(), 'running it again changes nothing');
    }

    public function test_a_row_another_table_still_uses_keeps_israel_logs_it_and_cascades_nothing(): void
    {
        $this->ddlStart();
        $this->ddlTable('zz_il_holder', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('country_id');
        });
        $il = Country::create(['iso' => 'IL', 'iso3' => 'ISR', 'e_name' => 'Israel', 'name' => 'X', 'phone_code' => '+972', 'status' => 1]);
        $this->ddlRow('countries', $il->id);
        $held = $this->ddlRow('zz_il_holder', (int) DB::table('zz_il_holder')->insertGetId(['country_id' => $il->id]));
        $free = $this->ddlRow('zz_il_holder', (int) DB::table('zz_il_holder')->insertGetId(['country_id' => $il->id + 100000]));

        \Illuminate\Support\Facades\Log::spy();
        $this->migration()->up();

        $this->assertTrue(Country::whereKey($il->id)->exists(), 'a country that something else uses is not deleted');
        $this->assertTrue(DB::table('zz_il_holder')->where('id', $held)->exists(), 'nothing cascades');
        $this->assertTrue(DB::table('zz_il_holder')->where('id', $free)->exists());
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once()->withArgs(fn ($m) => str_contains((string) $m, 'zz_il_holder'));
    }

    public function test_a_table_that_uses_another_country_does_not_keep_israel(): void
    {
        $this->ddlStart();
        $this->ddlTable('zz_il_holder', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('country_id');
        });
        $il = Country::create(['iso' => 'IL', 'iso3' => 'ISR', 'e_name' => 'Israel', 'name' => 'X', 'phone_code' => '+972', 'status' => 1]);
        $this->ddlRow('countries', $il->id);
        $this->ddlRow('zz_il_holder', (int) DB::table('zz_il_holder')->insertGetId(['country_id' => $il->id + 100000]));

        $this->migration()->up();

        $this->assertFalse(Country::whereKey($il->id)->exists());
    }

    public function test_israel_is_found_by_either_its_iso_or_its_iso3_and_nothing_else_goes(): void
    {
        $byIso = Country::create(['iso' => 'IL', 'iso3' => 'ZIL', 'e_name' => 'Isoland', 'name' => 'A', 'phone_code' => '+1', 'status' => 1]);
        $byIso3 = Country::create(['iso' => 'ZY', 'iso3' => 'ISR', 'e_name' => 'Isothree', 'name' => 'B', 'phone_code' => '+1', 'status' => 1]);
        $other = Country::create(['iso' => 'ZX', 'iso3' => 'ZXX', 'e_name' => 'Xland', 'name' => 'C', 'phone_code' => '+1', 'status' => 1]);

        $this->migration()->up();

        $this->assertFalse(Country::whereKey($byIso->id)->exists(), 'matched by iso IL');
        $this->assertFalse(Country::whereKey($byIso3->id)->exists(), 'matched by iso3 ISR');
        $this->assertTrue(Country::whereKey($other->id)->exists());
    }
}
