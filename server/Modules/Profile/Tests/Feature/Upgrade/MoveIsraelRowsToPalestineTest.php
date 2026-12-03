<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Upgrade;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Profile\Database\UpgradeTasks\MoveIsraelRowsToPalestine;
use Modules\Profile\PersonalData\Entities\Country;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Owner order (tracker 162): the Israel row a server kept (another table still pointed at it) goes to Palestine: every country_id of every table moves to
 * PS, the row is deleted, nothing else is deleted, and after it no table holds an Israel id. charge_countries is the table that kept the row on a server.
 * No DDL here: everything is rolled back.
 */
#[Group('needs:PaymentGateways')]
#[Group('needs:AdminPositions')]
#[Group('needs:Banners')]
final class MoveIsraelRowsToPalestineTest extends TestCase
{
    use DatabaseTransactions;

    private function israel(): Country
    {
        return Country::create(['iso' => 'IL', 'iso3' => 'ISR', 'e_name' => 'Israel', 'name' => 'X', 'phone_code' => '+972', 'status' => 1]);
    }

    private function charge(int $countryId): int
    {
        return (int) DB::table('charge_countries')->insertGetId(['country_id' => $countryId, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_every_table_that_pointed_at_israel_points_at_palestine_and_the_row_is_gone(): void
    {
        $ps = (int) Country::where('iso', 'PS')->value('id');
        if ($ps === 0) {
            $ps = (int) Country::create(['iso' => 'PS', 'iso3' => 'PSE', 'e_name' => 'Palestine', 'name' => 'P', 'phone_code' => '+970', 'status' => 1])->id;
        }
        $other = Country::create(['iso' => 'ZZ', 'iso3' => 'ZZZ', 'e_name' => 'Zedland', 'name' => 'Z', 'phone_code' => '+999', 'status' => 1]);
        $il = $this->israel();
        $a = $this->charge($il->id);
        $b = $this->charge($il->id);
        $c = $this->charge($other->id);
        $user = User::factory()->create(['country_id' => $il->id]);
        $bystander = User::factory()->create(['country_id' => $other->id]);
        $rowsBefore = DB::table('charge_countries')->count();
        $usersBefore = DB::table('users')->count();

        $this->assertGreaterThan(0, (new MoveIsraelRowsToPalestine())->run());

        $this->assertFalse(Country::whereKey($il->id)->exists());
        $this->assertSame(0, Country::where('iso', 'IL')->orWhere('iso3', 'ISR')->count());
        $this->assertSame($ps, (int) DB::table('charge_countries')->where('id', $a)->value('country_id'));
        $this->assertSame($ps, (int) DB::table('charge_countries')->where('id', $b)->value('country_id'));
        $this->assertSame($other->id, (int) DB::table('charge_countries')->where('id', $c)->value('country_id'), 'another country is not touched');
        $this->assertSame($rowsBefore, DB::table('charge_countries')->count(), 'no row of any table is deleted');
        $this->assertSame($usersBefore, DB::table('users')->count());
        $this->assertSame($ps, (int) DB::table('users')->where('id', $user->id)->value('country_id'));
        $this->assertSame($other->id, (int) DB::table('users')->where('id', $bystander->id)->value('country_id'));
        $this->assertSame(0, DB::table('charge_countries')->where('country_id', $il->id)->count() + DB::table('users')->where('country_id', $il->id)->count(), 'no table holds the Israel id');
    }

    public function test_a_server_without_a_palestine_row_turns_the_israel_row_into_it_in_place(): void
    {
        DB::table('countries')->where('iso', 'PS')->update(['iso' => 'P0', 'iso3' => 'P00']);
        $il = $this->israel();
        $a = $this->charge($il->id);

        (new MoveIsraelRowsToPalestine())->run();

        $row = Country::findOrFail($il->id);
        $this->assertSame('PS', $row->iso);
        $this->assertSame('Palestine', $row->e_name);
        $this->assertSame(0, Country::where('iso', 'IL')->orWhere('iso3', 'ISR')->count());
        $this->assertSame($il->id, (int) DB::table('charge_countries')->where('id', $a)->value('country_id'));
    }

    public function test_nothing_to_do_changes_nothing_and_a_second_run_is_a_noop(): void
    {
        $other = Country::create(['iso' => 'ZZ', 'iso3' => 'ZZZ', 'e_name' => 'Zedland', 'name' => 'Z', 'phone_code' => '+999', 'status' => 1]);
        $this->assertSame(0, (new MoveIsraelRowsToPalestine())->run());
        $this->assertTrue(Country::whereKey($other->id)->exists());
        $this->israel();
        (new MoveIsraelRowsToPalestine())->run();
        $this->assertSame(0, (new MoveIsraelRowsToPalestine())->run());
    }

    public function test_a_unique_key_that_palestine_already_holds_drops_the_israel_link_row_and_the_task_still_finishes(): void
    {
        $ps = (int) Country::where('iso', 'PS')->value('id');
        if ($ps === 0) {
            $ps = (int) Country::create(['iso' => 'PS', 'iso3' => 'PSE', 'e_name' => 'Palestine', 'name' => 'P', 'phone_code' => '+970', 'status' => 1])->id;
        }
        $other = Country::create(['iso' => 'ZZ', 'iso3' => 'ZZZ', 'e_name' => 'Zedland', 'name' => 'Z', 'phone_code' => '+999', 'status' => 1]);
        $il = $this->israel();
        $now = now();
        $r1 = DB::table('regions')->insertGetId(['name' => 'IL-T-1', 'manager_id' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $r2 = DB::table('regions')->insertGetId(['name' => 'IL-T-2', 'manager_id' => 0, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('region_countries')->whereIn('country_id', [$ps, $il->id, $other->id])->delete();
        $psLink = DB::table('region_countries')->insertGetId(['region_id' => $r1, 'country_id' => $ps, 'created_at' => $now, 'updated_at' => $now]);
        $ilLink = DB::table('region_countries')->insertGetId(['region_id' => $r2, 'country_id' => $il->id, 'created_at' => $now, 'updated_at' => $now]);
        $otherLink = DB::table('region_countries')->insertGetId(['region_id' => $r2, 'country_id' => $other->id, 'created_at' => $now, 'updated_at' => $now]);
        $charge = $this->charge($il->id);

        (new MoveIsraelRowsToPalestine())->run();

        $this->assertFalse(DB::table('region_countries')->where('id', $ilLink)->exists(), 'the Israel link is the duplicate');
        $this->assertSame($ps, (int) DB::table('region_countries')->where('id', $psLink)->value('country_id'), 'the Palestine link stays');
        $this->assertSame($r1, (int) DB::table('region_countries')->where('id', $psLink)->value('region_id'));
        $this->assertTrue(DB::table('region_countries')->where('id', $otherLink)->exists(), 'another link is not touched');
        $this->assertSame(1, DB::table('region_countries')->where('country_id', $ps)->count());
        $this->assertSame($ps, (int) DB::table('charge_countries')->where('id', $charge)->value('country_id'), 'the other tables still move');
        $this->assertFalse(Country::whereKey($il->id)->exists());
    }

    public function test_the_columns_with_other_names_and_the_text_columns_move_too(): void
    {
        $ps = (int) Country::where('iso', 'PS')->value('id');
        if ($ps === 0) {
            $ps = (int) Country::create(['iso' => 'PS', 'iso3' => 'PSE', 'e_name' => 'Palestine', 'name' => 'P', 'phone_code' => '+970', 'status' => 1])->id;
        }
        $il = $this->israel();
        $now = now();
        $carousel = DB::table('home_carousels')->insertGetId(['img' => 'x.png', 'type' => 'banner', 'created_at' => $now, 'updated_at' => $now]);
        $display = DB::table('home_carousel_displays')->insertGetId(['home_carousel_id' => $carousel, 'display_type' => 'country', 'booked_country_id' => $il->id, 'created_at' => $now, 'updated_at' => $now]);
        $user = User::factory()->create(['country_id' => $ps]);
        $request = DB::table('change_country_requests')->insertGetId(['country_id' => $ps, 'user_id' => $user->id, 'old_country' => $il->id, 'created_at' => $now, 'updated_at' => $now]);
        $flagUser = User::factory()->create();
        $egUser = User::factory()->create();
        DB::table('profiles')->updateOrInsert(['user_id' => $flagUser->id], ['country' => "\u{1F1EE}\u{1F1F1}"]);
        DB::table('profiles')->updateOrInsert(['user_id' => $egUser->id], ['country' => "\u{1F1EA}\u{1F1EC}"]);
        $codeUser = User::factory()->create();
        DB::table('profiles')->updateOrInsert(['user_id' => $codeUser->id], ['country' => 'il']);

        (new MoveIsraelRowsToPalestine())->run();

        $this->assertSame($ps, (int) DB::table('home_carousel_displays')->where('id', $display)->value('booked_country_id'));
        $this->assertSame($ps, (int) DB::table('change_country_requests')->where('id', $request)->value('old_country'));
        $this->assertSame("\u{1F1F5}\u{1F1F8}", DB::table('profiles')->where('user_id', $flagUser->id)->value('country'));
        $this->assertSame("\u{1F1EA}\u{1F1EC}", DB::table('profiles')->where('user_id', $egUser->id)->value('country'), 'another flag is not touched');
        $this->assertSame('PS', DB::table('profiles')->where('user_id', $codeUser->id)->value('country'));
    }
}
