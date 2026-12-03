<?php

namespace Modules\Profile\Tests\Feature\PersonalData;

use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Profile\PersonalData\Contracts\CountryCatalog;
use Modules\Profile\PersonalData\Entities\Country;
use Modules\Profile\PersonalData\Events\CountryChanged;
use Modules\Profile\PersonalData\Services\CountryOfUsers;
use Modules\Profile\PersonalData\Services\NewAccountCountry;
use Tests\TestCase;

/** The user-country add-on: its own list, the country a new account gets, who lives where by ISO, and the country-changed event. */
class CountryTest extends TestCase
{
    use DatabaseTransactions;

    private function country(int $id, string $iso, string $dial, int $status = 1, ?array $translations = null): Country
    {
        $country = Country::query()->forceCreate([
            'id' => $id, 'name' => "n$iso", 'e_name' => "E $iso", 'iso' => $iso, 'phone_code' => $dial, 'status' => $status,
        ]);
        // saving a country turns its name and English name into the catalogue entries (Country::boot), so the given languages are written straight
        if ($translations !== null) {
            DB::table('countries')->where('id', $id)->update(['translations' => json_encode($translations, JSON_UNESCAPED_UNICODE)]);
            $country->refresh();
        }

        return $country;
    }

    public function test_the_catalog_finds_by_iso_and_by_the_longest_dial_code_and_skips_the_disabled(): void
    {
        $this->country(9101, 'XA', '9701');
        $this->country(9102, 'XB', '97011');
        $this->country(9103, 'XC', '9909', 0);

        $catalog = app(CountryCatalog::class);

        $this->assertSame(9101, $catalog->findByIso('xa')->id);
        $this->assertNull($catalog->findByIso('XC'), 'a disabled country is not found');
        $this->assertNull($catalog->findByIso('ZZZ'));
        $this->assertSame(9102, $catalog->findByPhone('+97011555')->id, 'the longest dial code wins');
        $this->assertSame(9101, $catalog->findByPhone('009701 5551')->id);
        $this->assertNull($catalog->findByPhone('+9909123'), 'disabled');
        $this->assertSame(9101, $catalog->suggest('+970151', 'XB')->id, 'the phone beats the device region');
        $this->assertSame(9102, $catalog->suggest(null, 'XB')->id);
    }

    public function test_the_name_is_in_the_requested_language_else_english_else_the_stored_name(): void
    {
        $c = $this->country(9104, 'XD', '5', 1, ['ar' => 'دولة', 'en' => 'Land']);
        $catalog = app(CountryCatalog::class);

        $this->assertSame('دولة', $catalog->nameOf($c, 'ar'));
        $this->assertSame('Land', $catalog->nameOf($c, 'fr'));
        // a country saved with a name and an English name carries both as catalogue entries (Country::boot): the name is the Arabic one
        $this->assertSame('nXE', $catalog->nameOf($this->country(9105, 'XE', '6'), 'ar'));
        $this->assertSame('E XF', $catalog->nameOf($this->country(9106, 'XF', '7'), 'fr'));
    }

    public function test_a_new_account_gets_the_iso_country_then_the_phone_country_and_never_a_required_one(): void
    {
        $this->country(9101, 'XA', '9701');
        $this->country(9102, 'XB', '97011');
        $new = app(NewAccountCountry::class);

        $this->assertSame(['country_id' => 9101], $new->fieldsFor(['iso' => 'XA', 'phone' => '+97011555']));
        $this->assertSame(['country_id' => 9102], $new->fieldsFor(['iso' => null, 'phone' => '+97011555']));
        $this->assertSame([], $new->fieldsFor(['iso' => 'QQ', 'phone' => '+0000']), 'neither says: no country, and no error');
        $this->assertSame([], $new->fieldsFor([]));
    }

    public function test_the_sign_in_methods_ask_the_place_and_get_the_country(): void
    {
        $this->country(9101, 'XA', '9701');

        $this->assertSame(['country_id' => 9101], UserPayload::extras(null, 'new_account_fields', ['iso' => 'XA', 'phone' => null]));

        UserPayload::flush();
        $this->assertSame([], UserPayload::extras(null, 'new_account_fields', ['iso' => 'XA', 'phone' => null]), 'add-on not installed: nothing');
    }

    public function test_country_of_users_answers_by_iso_and_skips_users_without_a_country(): void
    {
        $this->country(9101, 'xa', '9701');
        $in = User::factory()->create(['country_id' => 9101]);
        $without = User::factory()->create(['country_id' => 0]);
        $unlisted = User::factory()->create(['country_id' => 9999]);

        $answer = app(CountryOfUsers::class)->iso([$in->id, $without->id, $unlisted->id, 0, -3]);

        $this->assertSame([$in->id => 'XA'], $answer);
        $this->assertSame([$in->id => 'XA'], UserPayload::value(null, 'country_of_users', null, [], ['ids' => [$in->id, $without->id]]));
        $this->assertSame([], app(CountryOfUsers::class)->iso([]));
    }

    public function test_the_event_fires_when_the_country_is_set_changed_or_cleared_and_not_otherwise(): void
    {
        $user = User::factory()->create(['country_id' => 0]);
        Event::fake([CountryChanged::class]);

        $user->update(['country_id' => 9101]);
        $user->update(['country_id' => 9102]);
        $user->update(['country_id' => 0]);
        $user->update(['name' => 'other name']);

        Event::assertDispatchedTimes(CountryChanged::class, 3);
        Event::assertDispatched(CountryChanged::class, fn ($e) => $e->userId === $user->id && $e->from === null && $e->to === 9101);
        Event::assertDispatched(CountryChanged::class, fn ($e) => $e->from === 9102 && $e->to === null);
    }
}
